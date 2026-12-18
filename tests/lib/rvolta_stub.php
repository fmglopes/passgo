<?php
/**
 * Stand-in for the R/Volta REST API, used by tests and for local demos:
 *
 *   php -S 127.0.0.1:9100 tests/lib/rvolta_stub.php
 *   RVOLTA_BASE_URL=http://127.0.0.1:9100            RVOLTA_API_KEY=test-key   -> normal behaviour
 *   RVOLTA_BASE_URL=http://127.0.0.1:9100/s/slow     RVOLTA_API_KEY=test-key   -> 5 s delay
 *
 * The scenario is chosen by the URL prefix /s/<scenario>, so no state is shared between requests.
 * It follows docs/INTEGRATION_RVOLTA.md section 4 (GET /api/v1/points, GET /api/v1/health).
 * Scenarios: ok, levels, slow, error500, error503, rate_limited, html, badjson, empty, invalid_items,
 *            extra_field, no_coords, unauthorized.
 */
const STUB_KEY = 'test-key';

$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$scenario = 'ok';
if (preg_match('#^/s/([a-z0-9_]+)(/.*)$#', $path, $m)) {
    $scenario = $m[1];
    $path = $m[2];
}

function reply(int $status, $body, string $type = 'application/json'): void
{
    http_response_code($status);
    header('Content-Type: ' . $type);
    echo is_string($body) ? $body : json_encode($body);
    exit;
}

function error_json(int $status, string $code, string $message, string $field = null): void
{
    $e = ['code' => $code, 'message' => $message];
    if ($field !== null) {
        $e['field'] = $field;
    }
    reply($status, ['error' => $e]);
}

function pt(string $id, string $type, string $name, float $lat, float $lng, ?int $fill, string $status = 'available', array $more = []): array
{
    $p = [
        'id' => $id, 'type' => $type, 'name' => $name, 'address' => 'Demo address, Porto',
        'latitude' => $lat, 'longitude' => $lng, 'fill_percent' => $fill, 'status' => $status,
        'updated_at' => gmdate('c', time() - 120),
    ];
    return array_merge($p, $more);
}

function haversine_m(float $lat1, float $lng1, float $lat2, float $lng2): int
{
    $r = 6371000;
    $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;
    return (int) round(2 * $r * asin(sqrt($a)));
}

if ($path === '/api/v1/health') {
    reply(200, ['status' => 'ok']);
}
if ($path !== '/api/v1/points' || $_SERVER['REQUEST_METHOD'] !== 'GET') {
    error_json(404, 'not_found', 'Unknown endpoint');
}

// ---- authentication (every scenario except health)
$auth = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
if ($scenario === 'unauthorized' || $auth !== 'Bearer ' . STUB_KEY) {
    error_json(401, 'unauthorized', 'Missing or invalid API key');
}

// ---- failure scenarios
switch ($scenario) {
    case 'error500':
        error_json(500, 'internal_error', 'Something broke');
    case 'error503':
        error_json(503, 'upstream_unavailable', 'Database is paused');
    case 'rate_limited':
        header('Retry-After: 30');
        error_json(429, 'rate_limited', 'Too many requests');
    case 'html':
        reply(200, '<html><body>Down for maintenance</body></html>', 'text/html');
    case 'badjson':
        reply(200, '{"data": [{"id": "m_1", "na');
}

// ---- data (ids are numbers written as text, like the real API; R/Volta has machines and kiosks only)
$centro = pt('1', 'automatic', 'Machine – Centro', 41.1500, -8.6100, 35, 'available', ['busy_level' => 'NOT_BUSY']);
$norte  = pt('2', 'automatic', 'Machine – Norte', 41.1700, -8.6300, 62, 'available', ['busy_level' => 'A_BIT_BUSY']);
$kiosk  = pt('3', 'kiosk', 'Kiosk – Campanhã', 41.1480, -8.5850, 20, 'available', ['busy_level' => 'NOT_BUSY']);
$closed = pt('4', 'automatic', 'Machine – Closed now', 41.1560, -8.6150, 10, 'closed', ['busy_level' => 'CLOSED']);

switch ($scenario) {
    case 'empty':
        $data = [];
        break;
    case 'levels':
        $data = [
            pt('101', 'automatic', 'Machine 35', 41.1500, -8.6100, 35),
            pt('102', 'automatic', 'Machine 79', 41.1510, -8.6100, 79),
            pt('103', 'automatic', 'Machine 80', 41.1520, -8.6100, 80),
            pt('104', 'automatic', 'Machine 94', 41.1530, -8.6100, 94),
            pt('105', 'automatic', 'Machine 95', 41.1540, -8.6100, 95),
            pt('106', 'automatic', 'Machine unknown', 41.1550, -8.6100, null),
            pt('107', 'automatic', 'Machine out of service', 41.1560, -8.6100, 10, 'unavailable'),
            $closed,
        ];
        break;
    case 'invalid_items':
        $data = [
            $centro,
            pt('bad1', 'automatic', 'Fill 120', 41.15, -8.61, 120),
            pt('bad2', 'automatic', 'Fill -5', 41.15, -8.61, -5),
            ['name' => 'No id', 'type' => 'automatic', 'status' => 'available', 'fill_percent' => 10],
            pt('bad3', 'robot', 'Wrong type', 41.15, -8.61, 10),
            pt('bad4', 'manual', 'Staffed points are not in R/Volta', 41.15, -8.61, null),
            pt('bad5', 'automatic', 'Latitude 200', 200.0, -8.61, 10),
            $centro, // duplicate id
            $kiosk,
        ];
        break;
    case 'extra_field':
        $data = [$centro + ['battery_level' => 77, 'firmware' => '2.1'], $kiosk + ['photo_url' => 'x']];
        break;
    case 'no_coords':
        $data = [pt('1', 'automatic', 'Machine – Centro', 0, 0, 35, 'available', ['latitude' => null, 'longitude' => null]), $kiosk];
        break;
    case 'slow':
        sleep(5);
        // fall through: normal data after the delay
    default:
        $data = [$centro, $norte, $kiosk, $closed];
}

// ---- query: type, lat/lng (adds distance and sorts), status, limit
$q = $_GET;
foreach (['lat', 'lng'] as $k) {
    if (isset($q[$k]) && (!is_numeric($q[$k]) || abs((float) $q[$k]) > ($k === 'lat' ? 90 : 180))) {
        error_json(400, 'invalid_parameter', "$k is not a valid coordinate", $k);
    }
}
if (isset($q['type']) && !in_array($q['type'], ['automatic', 'kiosk'], true)) {
    error_json(400, 'invalid_parameter', 'type must be automatic or kiosk', 'type');
}
$limit = 10;
if (isset($q['limit'])) {
    if (!ctype_digit((string) $q['limit']) || (int) $q['limit'] < 1 || (int) $q['limit'] > 50) {
        error_json(400, 'invalid_parameter', 'limit must be between 1 and 50', 'limit');
    }
    $limit = (int) $q['limit'];
}
if (isset($q['type'])) {
    $data = array_values(array_filter($data, function ($p) use ($q) { return isset($p['type']) && $p['type'] === $q['type']; }));
}
if (isset($q['status'])) {
    $want = explode(',', (string) $q['status']);
    $data = array_values(array_filter($data, function ($p) use ($want) { return isset($p['status']) && in_array($p['status'], $want, true); }));
}
if (isset($q['lat'], $q['lng'])) {
    foreach ($data as &$p) {
        if (isset($p['latitude'], $p['longitude']) && $p['latitude'] !== null) {
            $p['distance_m'] = haversine_m((float) $q['lat'], (float) $q['lng'], (float) $p['latitude'], (float) $p['longitude']);
        }
    }
    unset($p);
    usort($data, function ($a, $b) {
        return (isset($a['distance_m']) ? $a['distance_m'] : PHP_INT_MAX) <=> (isset($b['distance_m']) ? $b['distance_m'] : PHP_INT_MAX);
    });
}
$data = array_slice($data, 0, $limit);
reply(200, ['data' => $data, 'meta' => ['count' => count($data), 'api_version' => '1']]);
