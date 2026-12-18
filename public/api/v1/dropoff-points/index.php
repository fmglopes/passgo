<?php
// GET /api/v1/dropoff-points/ : staffed drop-off points with free places, for R/Volta (see docs/API_PASSGO.md).
// The trailing slash is part of the address: Apache serves this folder's index.php without any rewrite rule.
define('PASSGO_API', true);
require __DIR__ . '/../../../../src/bootstrap.php';

use PassGo\Api\ApiAuth;
use PassGo\Api\DropoffPoints;
use PassGo\Api\Json;
use PassGo\Database;
use PassGo\Repository\DropoffPointRepository;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    Json::error(405, 'method_not_allowed', 'Only GET is allowed.', null, ['Allow' => 'GET']);
    exit;
}
if (!ApiAuth::guard()) {
    exit;
}
$parsed = DropoffPoints::parseQuery($_GET);
if (isset($parsed['error'])) {
    Json::error(400, 'invalid_parameter', $parsed['error'][0], $parsed['error'][1]);
    exit;
}
try {
    $rows = (new DropoffPointRepository(Database::pdo()))->all(7);
} catch (Throwable $e) {
    error_log('PASS GO API error: ' . $e->getMessage());
    Json::error(503, 'service_unavailable', 'PASS GO cannot read its data right now. Try again in a moment.');
    exit;
}
$points = DropoffPoints::build($rows, $parsed['query'], DropoffPoints::baseUrl());
Json::send(200, ['data' => $points, 'meta' => ['count' => count($points), 'api_version' => Json::API_VERSION, 'window_days' => 7]]);
