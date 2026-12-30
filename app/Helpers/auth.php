<?php

declare(strict_types=1);

use TrailCart\Core\Csrf;
use TrailCart\Core\Database;
use TrailCart\Core\Session;
use TrailCart\Repositories\CartRepository;
use TrailCart\Services\CartService;

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('auth_user')) {
    /**
     * @return array{id: int, name: string, email: string, role: string}|null
     */
    function auth_user(): ?array
    {
        $user = Session::get('user');

        if (!is_array($user)) {
            return null;
        }

        if (
            !isset($user['id'], $user['name'], $user['email'], $user['role'])
            || !is_int($user['id'])
            || !is_string($user['name'])
            || !is_string($user['email'])
            || !is_string($user['role'])
        ) {
            return null;
        }

        return $user;
    }
}

if (!function_exists('auth_check')) {
    function auth_check(): bool
    {
        return auth_user() !== null;
    }
}

if (!function_exists('auth_role')) {
    function auth_role(): ?string
    {
        $user = auth_user();

        return $user['role'] ?? null;
    }
}

if (!function_exists('is_admin')) {
    function is_admin(): bool
    {
        return auth_role() === 'admin';
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Csrf::field();
    }
}

if (!function_exists('cart_badge_count')) {
    function cart_badge_count(): int
    {
        try {
            $user = auth_user();
            if ($user === null) {
                $raw = Session::get('guest_cart', []);
                if (!is_array($raw)) {
                    return 0;
                }
                $sum = 0;
                foreach ($raw as $qty) {
                    if (is_int($qty) && $qty > 0) {
                        $sum += $qty;
                    }
                }
                return $sum;
            }

            $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
            $pdo = Database::connection($dbConfig);
            $service = new CartService(new CartRepository($pdo));

            return $service->getCartItemCount();
        } catch (Throwable) {
            return 0;
        }
    }
}
