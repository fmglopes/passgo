<?php
namespace PassGo\Api;

/** JSON answers of the REST API. Same error shape as R/Volta: {"error":{"code","message","field?"}}. */
class Json
{
    const API_VERSION = '1';

    public static function send(int $status, array $body, array $headers = []): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    public static function error(int $status, string $code, string $message, ?string $field = null, array $headers = []): void
    {
        $error = ['code' => $code, 'message' => $message];
        if ($field !== null) {
            $error['field'] = $field;
        }
        self::send($status, ['error' => $error], $headers);
    }
}
