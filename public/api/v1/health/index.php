<?php
// GET /api/v1/health/ : no key, does not touch the database.
define('PASSGO_API', true);
require __DIR__ . '/../../../../src/bootstrap.php';

use PassGo\Api\Json;

Json::send(200, ['status' => 'ok', 'api_version' => Json::API_VERSION]);
