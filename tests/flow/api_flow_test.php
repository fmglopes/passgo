<?php
// HTTP tests of the REST API used by R/Volta, against the real PHP web server.

function api_call(string $path, array $opt = []): array
{
    $ch = curl_init($GLOBALS['BASE'] . $path);
    $headers = [];
    if (array_key_exists('auth', $opt) ? $opt['auth'] !== null : true) {
        $headers[] = 'Authorization: ' . ($opt['auth'] ?? 'Bearer test-api-key-0123456789');
    }
    $respHeaders = [];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $opt['method'] ?? 'GET',
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$respHeaders) {
            if (strpos($h, ':') !== false) {
                [$n, $v] = explode(':', $h, 2);
                $respHeaders[strtolower(trim($n))] = trim($v);
            }
            return strlen($h);
        },
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'headers' => $respHeaders, 'json' => json_decode((string) $body, true), 'body' => (string) $body];
}

section('PASS GO API over HTTP (used by R/Volta)');

test('health answers without a key and without a cookie', function () {
    $r = api_call('/api/v1/health/', ['auth' => null]);
    assertSame(200, $r['status']);
    assertSame('ok', $r['json']['status']);
    assertTrue(!isset($r['headers']['set-cookie']), 'no session cookie');
});

test('no key gives 401 with the same error shape as R/Volta, and no data', function () {
    $r = api_call('/api/v1/dropoff-points/', ['auth' => null]);
    assertSame(401, $r['status']);
    assertSame('unauthorized', $r['json']['error']['code']);
    assertSame('Bearer', $r['headers']['www-authenticate']);
    assertTrue(!isset($r['json']['data']));
});

test('a wrong key gives 401', function () {
    assertSame(401, api_call('/api/v1/dropoff-points/', ['auth' => 'Bearer wrong'])['status']);
});

test('a correct key lists the staffed points as JSON, never cached, without a cookie', function () {
    $r = api_call('/api/v1/dropoff-points/');
    assertSame(200, $r['status']);
    assertContains('application/json', $r['headers']['content-type']);
    assertSame('no-store', $r['headers']['cache-control']);
    assertTrue(!isset($r['headers']['set-cookie']), 'no session cookie');
    assertSame(10, $r['json']['meta']['count']);  // default limit
    assertSame('1', $r['json']['meta']['api_version']);
    assertContains('https://passgo.example/book.php?service=', $r['json']['data'][0]['booking_url']);
    assertContains('&point=', $r['json']['data'][0]['booking_url']);
});

test('bad parameters give 400 and name the field', function () {
    $r = api_call('/api/v1/dropoff-points/?lat=95&lng=0');
    assertSame(400, $r['status']);
    assertSame('invalid_parameter', $r['json']['error']['code']);
    assertSame('lat', $r['json']['error']['field']);
    assertSame('limit', api_call('/api/v1/dropoff-points/?limit=999')['json']['error']['field']);
});

test('only GET is allowed: POST and DELETE give 405 with Allow', function () {
    foreach (['POST', 'DELETE', 'PUT'] as $m) {
        $r = api_call('/api/v1/dropoff-points/', ['method' => $m]);
        assertSame(405, $r['status'], $m);
        assertSame('GET', $r['headers']['allow']);
    }
});

test('the API cannot be used to read personal data: the answer has no user or ticket fields', function () {
    $r = api_call('/api/v1/dropoff-points/?limit=20');
    assertNotContains('ticket', $r['body']);
    assertNotContains('email', $r['body']);
    assertNotContains('user', strtolower($r['body']));
});
