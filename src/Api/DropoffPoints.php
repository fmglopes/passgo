<?php
namespace PassGo\Api;

use PassGo\Integration\PayoutMethod;

/** GET /api/v1/dropoff-points: query rules and the shape of the answer. Pure functions, easy to test. */
class DropoffPoints
{
    const MAX_LIMIT = 20;
    const DEFAULT_LIMIT = 10;

    /** @return array ['query' => [...]] or ['error' => [message, field]] */
    public static function parseQuery(array $get): array
    {
        $query = ['lat' => null, 'lng' => null, 'limit' => self::DEFAULT_LIMIT];
        if (isset($get['lat']) !== isset($get['lng'])) {
            return ['error' => ['lat and lng must be given together', isset($get['lat']) ? 'lng' : 'lat']];
        }
        if (isset($get['lat'])) {
            foreach (['lat' => 90, 'lng' => 180] as $name => $max) {
                $raw = $get[$name];
                if (!is_string($raw) || !preg_match('/^-?\d+(\.\d+)?$/', $raw) || abs((float) $raw) > $max) {
                    return ['error' => [$name . ' must be a number between -' . $max . ' and ' . $max, $name]];
                }
                $query[$name] = (float) $raw;
            }
        }
        if (isset($get['limit'])) {
            $raw = $get['limit'];
            if (!is_string($raw) || !preg_match('/^\d+$/', $raw) || (int) $raw < 1 || (int) $raw > self::MAX_LIMIT) {
                return ['error' => ['limit must be between 1 and ' . self::MAX_LIMIT, 'limit']];
            }
            $query['limit'] = (int) $raw;
        }
        return ['query' => $query];
    }

    /** Great-circle distance in metres. */
    public static function distanceMetres(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $r = 6371000.0;
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $a = sin(($p2 - $p1) / 2) ** 2 + cos($p1) * cos($p2) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;
        return (int) round(2 * $r * asin(min(1.0, sqrt($a))));
    }

    /**
     * Rows from DropoffPointRepository to the public shape. Points with free places come first;
     * with lat+lng, nearer first (then by name). No personal data: only what the point publishes.
     */
    public static function build(array $rows, array $query, string $baseUrl): array
    {
        $out = [];
        foreach ($rows as $row) {
            $retailer = $row['retailer'] !== null && $row['retailer'] !== '' ? (string) $row['retailer'] : null;
            $hasCoords = $row['latitude'] !== null && $row['longitude'] !== null;
            $item = [
                'id'            => (string) $row['institution_id'],
                'service_id'    => (int) $row['service_id'],
                'name'          => (string) $row['name'],
                'address'       => (string) $row['address'],
                'city'          => (string) $row['city'],
                'latitude'      => $hasCoords ? (float) $row['latitude'] : null,
                'longitude'     => $hasCoords ? (float) $row['longitude'] : null,
                'opening_hours' => (string) $row['opening_hours'],
                'retailer'      => $retailer,
                'payout_methods' => PayoutMethod::allowedFor($retailer),
                'free_places'   => (int) $row['free_places'],
                'next_free_at'  => $row['next_free_at'] !== null ? to_datetime($row['next_free_at'])->format(DATE_ATOM) : null,
                'booking_url'   => rtrim($baseUrl, '/') . '/book.php?service=' . (int) $row['service_id'] . '&point=' . (int) $row['institution_id'],
            ];
            if ($query['lat'] !== null && $hasCoords) {
                $item['distance_m'] = self::distanceMetres($query['lat'], $query['lng'], (float) $row['latitude'], (float) $row['longitude']);
            }
            $out[] = $item;
        }
        usort($out, function ($a, $b) use ($query) {
            $free = ($b['free_places'] > 0) <=> ($a['free_places'] > 0);
            if ($free !== 0) {
                return $free;
            }
            if ($query['lat'] !== null) {
                $d = ($a['distance_m'] ?? PHP_INT_MAX) <=> ($b['distance_m'] ?? PHP_INT_MAX);
                if ($d !== 0) {
                    return $d;
                }
            }
            return strcmp($a['name'], $b['name']);
        });
        return array_slice($out, 0, $query['limit']);
    }

    /** Public address of PASS GO, used to build booking links. */
    public static function baseUrl(): string
    {
        foreach (['PASSGO_PUBLIC_URL', 'RENDER_EXTERNAL_URL'] as $name) {
            $v = getenv($name);
            if ($v !== false && $v !== '') {
                return rtrim($v, '/');
            }
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        return ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
}
