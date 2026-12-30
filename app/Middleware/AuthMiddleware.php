<?php

declare(strict_types=1);

namespace TrailCart\Middleware;

use TrailCart\Core\Session;

class AuthMiddleware
{
    public function handle(): bool
    {
        Session::start();

        if (auth_check()) {
            return true;
        }

        $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $path = parse_url($requestUri, PHP_URL_PATH);

        if (is_string($path) && str_starts_with($path, '/') && !str_starts_with($path, '//')) {
            $query = parse_url($requestUri, PHP_URL_QUERY);
            $intended = is_string($query) && $query !== '' ? "{$path}?{$query}" : $path;
            Session::set('intended_url', $intended);
        }

        Session::flash('error', 'Please sign in to continue.');
        http_response_code(302);
        header('Location: /login');

        return false;
    }
}
