<?php

declare(strict_types=1);

namespace TrailCart\Core;

class Session
{
    private const SESSION_NAME = 'trailcart_session';
    private const LIFETIME_SECONDS = 7200;
    private const LAST_ACTIVITY_KEY = '_last_activity';
    private const FLASH_KEY = '_flash';

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::enforceIdleTimeout();
            return;
        }

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.cookie_httponly', '1');
            ini_set('session.gc_maxlifetime', (string) self::LIFETIME_SECONDS);

            session_name(self::SESSION_NAME);

            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => self::isHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        self::enforceIdleTimeout();
    }

    public static function regenerate(): void
    {
        self::start();

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION[self::LAST_ACTIVITY_KEY] = time();
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::start();

        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::start();

        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        self::start();

        return array_key_exists($key, $_SESSION);
    }

    public static function remove(string $key): void
    {
        self::start();

        unset($_SESSION[$key]);
    }

    public static function flash(string $key, mixed $value): void
    {
        self::start();

        if (!isset($_SESSION[self::FLASH_KEY]) || !is_array($_SESSION[self::FLASH_KEY])) {
            $_SESSION[self::FLASH_KEY] = [];
        }

        $_SESSION[self::FLASH_KEY][$key] = $value;
    }

    public static function getFlash(string $key, mixed $default = null): mixed
    {
        self::start();

        if (!isset($_SESSION[self::FLASH_KEY]) || !is_array($_SESSION[self::FLASH_KEY])) {
            return $default;
        }

        if (!array_key_exists($key, $_SESSION[self::FLASH_KEY])) {
            return $default;
        }

        $value = $_SESSION[self::FLASH_KEY][$key];
        unset($_SESSION[self::FLASH_KEY][$key]);

        return $value;
    }

    public static function destroy(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            if (PHP_SAPI !== 'cli' && !headers_sent()) {
                self::expireCookie();
            }
            return;
        }

        $_SESSION = [];

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            self::expireCookie();
        }

        session_destroy();
    }

    public static function id(): string
    {
        self::start();

        return session_id();
    }

    /**
     * Detects whether the effective client connection is HTTPS.
     *
     * Honours X-Forwarded-Proto ONLY when REMOTE_ADDR matches an explicitly
     * configured trusted proxy IP or CIDR range (TRUSTED_PROXIES).
     *
     * @param list<string>|null $trustedProxies
     */
    public static function isHttps(?array $trustedProxies = null): bool
    {
        $https = $_SERVER['HTTPS'] ?? '';

        if (is_string($https) && $https !== '' && strtolower($https) !== 'off') {
            return true;
        }

        if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }

        if ($trustedProxies === null) {
            $trustedProxies = Env::list('TRUSTED_PROXIES');
        }

        if ($trustedProxies === []) {
            return false;
        }

        $remoteAddr = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($remoteAddr === '' || !self::isTrustedProxy($remoteAddr, $trustedProxies)) {
            return false;
        }

        $forwardedProto = trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        if ($forwardedProto === '') {
            return false;
        }

        // Take the left-most client-facing protocol when proxies append values.
        $primaryProto = strtolower(trim(explode(',', $forwardedProto)[0]));

        return $primaryProto === 'https';
    }

    /**
     * @param list<string> $trustedProxies
     */
    private static function isTrustedProxy(string $ip, array $trustedProxies): bool
    {
        $ipBin = @inet_pton($ip);
        if ($ipBin === false) {
            return false;
        }

        foreach ($trustedProxies as $entry) {
            $candidate = trim($entry);
            if ($candidate === '') {
                continue;
            }

            if (!str_contains($candidate, '/')) {
                $candidateBin = @inet_pton($candidate);
                if ($candidateBin !== false && $candidateBin === $ipBin) {
                    return true;
                }
                continue;
            }

            [$subnet, $prefixLenRaw] = explode('/', $candidate, 2);
            $subnetBin = @inet_pton(trim($subnet));
            if ($subnetBin === false || strlen($subnetBin) !== strlen($ipBin) || !ctype_digit(trim($prefixLenRaw))) {
                continue;
            }

            $maxBits = strlen($ipBin) * 8;
            $prefixLen = (int) trim($prefixLenRaw);
            if ($prefixLen < 0 || $prefixLen > $maxBits) {
                continue;
            }

            $fullBytes = intdiv($prefixLen, 8);
            $remainingBits = $prefixLen % 8;

            if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
                continue;
            }

            if ($remainingBits > 0) {
                $mask = (0xFF << (8 - $remainingBits)) & 0xFF;
                if ((ord($ipBin[$fullBytes]) & $mask) !== (ord($subnetBin[$fullBytes]) & $mask)) {
                    continue;
                }
            }

            return true;
        }

        return false;
    }

    private static function enforceIdleTimeout(): void
    {
        $now = time();
        $lastActivity = $_SESSION[self::LAST_ACTIVITY_KEY] ?? null;

        if (is_int($lastActivity) && ($now - $lastActivity) > self::LIFETIME_SECONDS) {
            $_SESSION = [];

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
        }

        $_SESSION[self::LAST_ACTIVITY_KEY] = $now;
    }

    private static function expireCookie(): void
    {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 3600,
                'path' => $params['path'] !== '' ? $params['path'] : '/',
                'domain' => $params['domain'],
                'secure' => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] !== '' ? $params['samesite'] : 'Lax',
            ]
        );
    }
}
