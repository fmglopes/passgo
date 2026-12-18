<?php
namespace PassGo\Api;

/**
 * Authentication between the two systems: a shared secret in "Authorization: Bearer <key>".
 * The key (PASSGO_API_KEY) lives only in the environment of PASS GO (Render) and of R/Volta (Vercel).
 */
class ApiAuth
{
    /** @return string|null null = allowed; 'not_configured' (no key on the server) or 'unauthorized' */
    public static function check(?string $authorizationHeader, ?string $expectedKey): ?string
    {
        if ($expectedKey === null || $expectedKey === '') {
            return 'not_configured'; // the API never runs open
        }
        if ($authorizationHeader === null || !preg_match('/^Bearer (.+)$/', $authorizationHeader, $m)) {
            return 'unauthorized';
        }
        return hash_equals($expectedKey, $m[1]) ? null : 'unauthorized';
    }

    /** The Authorization header, however the web server hands it to PHP (Apache needs the SetEnvIf in docker/). */
    public static function headerFromServer(): ?string
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            if (!empty($_SERVER[$key])) {
                return (string) $_SERVER[$key];
            }
        }
        if (function_exists('apache_request_headers')) {
            foreach (apache_request_headers() as $name => $value) {
                if (strtolower($name) === 'authorization') {
                    return (string) $value;
                }
            }
        }
        return null;
    }

    /** Answers 401/503 and returns false when the request must stop. */
    public static function guard(): bool
    {
        $result = self::check(self::headerFromServer(), getenv('PASSGO_API_KEY') ?: null);
        if ($result === null) {
            return true;
        }
        if ($result === 'not_configured') {
            Json::error(503, 'not_configured', 'The API key is not configured on the server.');
        } else {
            Json::error(401, 'unauthorized', 'Missing or invalid API key', null, ['WWW-Authenticate' => 'Bearer']);
        }
        return false;
    }
}
