<?php

declare(strict_types=1);

namespace TrailCart\Core;

use Dotenv\Dotenv;

/**
 * Centralised environment loader and accessor.
 *
 * Precedence (highest to lowest):
 *   1. Server/OS environment variables returned by getenv()
 *   2. $_ENV populated by Dotenv or SAPI
 *   3. $_SERVER populated by web server SetEnv / FastCGI params
 *   4. Supplied default value
 *
 * Never exposes values over HTTP.
 */
final class Env
{
    /**
     * Safely loads `<projectRoot>/.env` when present without overwriting
     * server-provided environment variables.
     */
    public static function load(string $projectRoot): void
    {
        if (is_file($projectRoot . '/.env')) {
            Dotenv::createImmutable($projectRoot)->safeLoad();
        }
    }

    /**
     * Reads an environment variable with server env precedence via getenv().
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        $osValue = getenv($key);
        if ($osValue !== false) {
            return (string) $osValue;
        }

        if (array_key_exists($key, $_ENV) && is_scalar($_ENV[$key])) {
            return (string) $_ENV[$key];
        }

        if (array_key_exists($key, $_SERVER) && is_scalar($_SERVER[$key])) {
            return (string) $_SERVER[$key];
        }

        return $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $raw = self::get($key);
        if ($raw === null || trim($raw) === '') {
            return $default;
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Parses a comma-separated list (e.g. TRUSTED_PROXIES=127.0.0.1,10.0.0.0/8).
     *
     * @return list<string>
     */
    public static function list(string $key): array
    {
        $raw = self::get($key, '');
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $items = [];
        foreach (explode(',', $raw) as $part) {
            $trimmed = trim($part);
            if ($trimmed !== '') {
                $items[] = $trimmed;
            }
        }

        return $items;
    }

    /**
     * Returns sensitive configured secret values for log/output redaction.
     *
     * @return list<string>
     */
    public static function configuredSecrets(): array
    {
        $secrets = [];
        foreach (['DB_PASSWORD', 'RAZORPAY_KEY_SECRET', 'RAZORPAY_WEBHOOK_SECRET'] as $key) {
            $val = self::get($key, '');
            if (is_string($val) && strlen($val) >= 4) {
                $secrets[] = $val;
            }
        }

        return $secrets;
    }
}
