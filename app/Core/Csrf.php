<?php

declare(strict_types=1);

namespace TrailCart\Core;

class Csrf
{
    private const SESSION_KEY = '_csrf_token';
    private const TOKEN_BYTES = 32;

    public static function token(): string
    {
        $existing = Session::get(self::SESSION_KEY);

        if (is_string($existing) && strlen($existing) === self::TOKEN_BYTES * 2) {
            return $existing;
        }

        return self::rotate();
    }

    public static function rotate(): string
    {
        $token = bin2hex(random_bytes(self::TOKEN_BYTES));
        Session::set(self::SESSION_KEY, $token);

        return $token;
    }

    public static function validate(?string $submittedToken): bool
    {
        if (!is_string($submittedToken) || $submittedToken === '') {
            return false;
        }

        $sessionToken = Session::get(self::SESSION_KEY);

        if (!is_string($sessionToken) || $sessionToken === '') {
            return false;
        }

        return hash_equals($sessionToken, $submittedToken);
    }

    public static function field(): string
    {
        $escaped = htmlspecialchars(self::token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<input type="hidden" name="_csrf_token" value="' . $escaped . '">';
    }
}
