<?php

declare(strict_types=1);

namespace TrailCart\Middleware;

use TrailCart\Core\Session;

class AdminMiddleware
{
    public function handle(): bool
    {
        Session::start();

        if (!auth_check()) {
            Session::flash('error', 'Please sign in to access the admin area.');
            http_response_code(302);
            header('Location: /login');

            return false;
        }

        if (!is_admin()) {
            http_response_code(403);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html>'
                . '<html lang="en">'
                . '<head>'
                . '<meta charset="UTF-8">'
                . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
                . '<title>403 Forbidden — TrailCart</title>'
                . '<script src="https://cdn.tailwindcss.com"></script>'
                . '</head>'
                . '<body class="min-h-screen bg-[#f5f3ee] text-[#1c1f1d] flex items-center justify-center p-6">'
                . '<main class="max-w-md w-full bg-white border border-[#ddd7cb] rounded-2xl p-8 text-center shadow-sm">'
                . '<p class="text-xs font-semibold uppercase tracking-[0.2em] text-[#c47d3b]">Error 403</p>'
                . '<h1 class="mt-2 text-2xl font-semibold text-[#1f3a2e]">Access Denied</h1>'
                . '<p class="mt-3 text-sm text-[#4a524d]">You do not have permission to view this page.</p>'
                . '<a href="/" class="mt-6 inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-5 py-2.5 text-sm font-medium text-white hover:bg-[#2e5241] transition">Return Home</a>'
                . '</main>'
                . '</body>'
                . '</html>';

            return false;
        }

        return true;
    }
}
