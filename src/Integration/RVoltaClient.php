<?php
namespace PassGo\Integration;

/**
 * Calls the R/Volta REST API (GET /api/v1/points: machines and kiosks) from the SERVER side.
 * Contract: docs/INTEGRATION_RVOLTA.md section 4. Failure behaviour: docs/TEST_PLAN_INTEGRATION.md rule R1.
 *
 * The result of points() is always an array and never throws:
 *   status  'live'        data just fetched from R/Volta
 *           'cached'      recent data (younger than cache_ttl) served without calling R/Volta
 *           'stale'       R/Volta failed; older data (up to stale_max) is shown, with its age
 *           'unavailable' R/Volta failed and there is nothing usable to show
 *   points, fetched_at, age (seconds), error (short code), dropped (invalid items ignored)
 */
class RVoltaClient
{
    // R/Volta has automatic machines and kiosks (large machines). It has no staffed points.
    const TYPES    = ['automatic', 'kiosk'];
    const STATUSES = ['available', 'full', 'unavailable', 'closed'];

    private $baseUrl;
    private $apiKey;
    private $connectTimeout;
    private $timeout;
    private $cacheTtl;
    private $staleMax;
    private $cacheDir;
    private $transport;
    private $clock;

    /**
     * @param array         $opt       base_url, api_key, connect_timeout, timeout, cache_ttl, stale_max, cache_dir
     * @param callable|null $transport function (string $url, array $headers, float $connect, float $timeout): array [int $http, string $body, ?string $error]
     * @param callable|null $clock     function (): int, current time (replaced in tests)
     */
    public function __construct(array $opt, ?callable $transport = null, ?callable $clock = null)
    {
        $this->baseUrl        = rtrim((string) ($opt['base_url'] ?? ''), '/');
        $this->apiKey         = (string) ($opt['api_key'] ?? '');
        $this->connectTimeout = (float) ($opt['connect_timeout'] ?? 1);
        $this->timeout        = (float) ($opt['timeout'] ?? 3);
        $this->cacheTtl       = (int) ($opt['cache_ttl'] ?? 60);
        $this->staleMax       = (int) ($opt['stale_max'] ?? 3600);
        $this->cacheDir       = (string) ($opt['cache_dir'] ?? sys_get_temp_dir());
        $this->transport      = $transport ?: [self::class, 'curlTransport'];
        $this->clock          = $clock ?: 'time';
    }

    public static function fromConfig(): self
    {
        return new self((array) config('rvolta', []));
    }

    /** @param array $query optional: type, lat, lng, limit, status */
    public function points(array $query = []): array
    {
        if ($this->baseUrl === '') {
            return self::result('unavailable', [], null, 'not_configured');
        }
        $now = (int) call_user_func($this->clock);
        $cached = $this->readCache($query);

        if ($cached !== null && ($now - $cached['fetched_at']) < $this->cacheTtl) {
            return self::result('cached', $cached['points'], $cached['fetched_at'], null, $now);
        }

        $live = $this->fetch($query);
        if ($live['error'] === null) {
            // Only a fully valid response ever replaces the cache.
            $this->writeCache($query, $now, $live['points']);
            return self::result('live', $live['points'], $now, null, $now, $live['dropped']);
        }

        error_log('PASS GO: R/Volta call failed (' . $live['error'] . ')');
        if ($cached !== null && ($now - $cached['fetched_at']) <= $this->staleMax) {
            return self::result('stale', $cached['points'], $cached['fetched_at'], $live['error'], $now);
        }
        return self::result('unavailable', [], null, $live['error'], $now);
    }

    // ------------------------------------------------------------- HTTP

    /** @return array ['error' => ?string, 'points' => array, 'dropped' => int] */
    private function fetch(array $query): array
    {
        $url = $this->baseUrl . '/api/v1/points' . ($query ? '?' . http_build_query($query) : '');
        $headers = ['Accept: application/json', 'Authorization: Bearer ' . $this->apiKey];
        list($http, $body, $netError) = call_user_func($this->transport, $url, $headers, $this->connectTimeout, $this->timeout);

        if ($netError !== null) {
            return ['error' => $netError, 'points' => [], 'dropped' => 0];
        }
        if ($http === 401 || $http === 403) {
            return ['error' => 'auth_failed', 'points' => [], 'dropped' => 0];
        }
        if ($http === 429) {
            return ['error' => 'rate_limited', 'points' => [], 'dropped' => 0];
        }
        if ($http !== 200) {
            return ['error' => 'http_' . $http, 'points' => [], 'dropped' => 0];
        }
        $json = json_decode($body, true);
        if (!is_array($json) || !isset($json['data']) || !is_array($json['data']) || self::isAssoc($json['data'])) {
            return ['error' => 'invalid_response', 'points' => [], 'dropped' => 0];
        }
        $points = [];
        $dropped = 0;
        $seen = [];
        foreach ($json['data'] as $raw) {
            $p = is_array($raw) ? self::validatePoint($raw) : null;
            if ($p === null || isset($seen[$p['id']])) {
                $dropped++;
                continue;
            }
            $seen[$p['id']] = true;
            $points[] = $p;
        }
        if ($dropped > 0) {
            error_log('PASS GO: R/Volta sent ' . $dropped . ' invalid or duplicate point(s); ignored');
        }
        return ['error' => null, 'points' => $points, 'dropped' => $dropped];
    }

    /** Default transport: cURL with hard timeouts. Never prints the key. */
    public static function curlTransport(string $url, array $headers, float $connect, float $timeout): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT_MS => (int) ($connect * 1000),
            CURLOPT_TIMEOUT_MS     => (int) ($timeout * 1000),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXFILESIZE    => 1048576,
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($errno !== 0 || $body === false) {
            return [0, '', $errno === CURLE_OPERATION_TIMEDOUT ? 'timeout' : 'unreachable'];
        }
        return [$http, (string) $body, null];
    }

    // ------------------------------------------------------- validation

    /**
     * Check one item against the contract. Returns the cleaned point, or null when it cannot be trusted.
     * Unknown extra fields are ignored (so R/Volta can add fields without breaking PASS GO).
     */
    public static function validatePoint(array $raw): ?array
    {
        $id = $raw['id'] ?? null;
        $name = $raw['name'] ?? null;
        $type = $raw['type'] ?? null;
        $status = $raw['status'] ?? null;
        if (!is_string($id) || $id === '' || strlen($id) > 40) {
            return null;
        }
        if (!is_string($name) || trim($name) === '' || !in_array($type, self::TYPES, true) || !in_array($status, self::STATUSES, true)) {
            return null;
        }

        $fill = $raw['fill_percent'] ?? null;
        if ($fill !== null) {
            // The contract says integer; a JS backend may send 62.5, so numbers are accepted and rounded.
            if (!is_int($fill) && !is_float($fill)) {
                return null;
            }
            $fill = (int) round($fill);
            if ($fill < 0 || $fill > 100) {
                return null;
            }
        }

        $lat = $raw['latitude'] ?? null;
        $lng = $raw['longitude'] ?? null;
        foreach ([[$lat, 90], [$lng, 180]] as $pair) {
            if ($pair[0] !== null && (!is_numeric($pair[0]) || abs((float) $pair[0]) > $pair[1])) {
                return null;
            }
        }

        $dist = $raw['distance_m'] ?? null;
        if ($dist !== null && (!is_numeric($dist) || $dist < 0)) {
            return null;
        }

        $updated = null;
        if (isset($raw['updated_at']) && is_string($raw['updated_at'])) {
            $ts = strtotime($raw['updated_at']);
            $updated = $ts === false ? null : $ts;
        }

        return [
            'id'           => $id,
            'type'         => $type,
            'name'         => trim($name),
            'address'      => isset($raw['address']) && is_string($raw['address']) ? $raw['address'] : '',
            'latitude'     => $lat === null ? null : (float) $lat,
            'longitude'    => $lng === null ? null : (float) $lng,
            'fill_percent' => $fill,
            'status'       => $status,
            'opening_hours'=> isset($raw['opening_hours']) && is_string($raw['opening_hours']) ? $raw['opening_hours'] : '',
            'distance_m'   => $dist === null ? null : (int) round((float) $dist),
            'updated_at'   => $updated,
        ];
    }

    // ------------------------------------------------------------ cache

    private function cacheFile(array $query): string
    {
        ksort($query);
        return rtrim($this->cacheDir, '/') . '/passgo_rvolta_' . sha1($this->baseUrl . '|' . json_encode($query)) . '.json';
    }

    private function readCache(array $query): ?array
    {
        $file = $this->cacheFile($query);
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($file), true);
        if (!is_array($data) || !isset($data['fetched_at'], $data['points']) || !is_int($data['fetched_at']) || !is_array($data['points'])) {
            return null;
        }
        return ['fetched_at' => $data['fetched_at'], 'points' => $data['points']];
    }

    private function writeCache(array $query, int $now, array $points): void
    {
        $file = $this->cacheFile($query);
        $tmp = $file . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, json_encode(['fetched_at' => $now, 'points' => $points])) !== false) {
            @rename($tmp, $file); // atomic: a reader never sees half a file
        }
    }

    // ----------------------------------------------------------- helpers

    private static function result(string $status, array $points, ?int $fetchedAt, ?string $error, ?int $now = null, int $dropped = 0): array
    {
        return [
            'status'     => $status,
            'points'     => $points,
            'fetched_at' => $fetchedAt,
            'age'        => ($fetchedAt !== null && $now !== null) ? max(0, $now - $fetchedAt) : null,
            'error'      => $error,
            'dropped'    => $dropped,
        ];
    }

    private static function isAssoc(array $a): bool
    {
        return $a !== [] && array_keys($a) !== range(0, count($a) - 1);
    }
}
