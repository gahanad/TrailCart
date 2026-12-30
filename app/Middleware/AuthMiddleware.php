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

        Session::flash('error', 'Please sign in to continue.');
        http_response_code(302);
        header('Location: /login');

        return false;
    }
}
