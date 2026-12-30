<?php

declare(strict_types=1);

namespace TrailCart\Middleware;

use TrailCart\Core\Csrf;

class CsrfMiddleware
{
    private const PROTECTED_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function handle(): bool
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        if (!in_array($method, self::PROTECTED_METHODS, true)) {
            return true;
        }

        $submittedToken = $_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

        if (!is_string($submittedToken) || !Csrf::validate($submittedToken)) {
            http_response_code(419);

            if ($this->expectsJson()) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'ok' => false,
                    'error' => 'Invalid or expired security token. Please refresh the page and try again.',
                ], JSON_THROW_ON_ERROR);

                return false;
            }

            header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html>'
                . '<html lang="en">'
                . '<head>'
                . '<meta charset="UTF-8">'
                . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
                . '<title>419 Page Expired — TrailCart</title>'
                . '<script src="https://cdn.tailwindcss.com"></script>'
                . '</head>'
                . '<body class="min-h-screen bg-[#f5f3ee] text-[#1c1f1d] flex items-center justify-center p-6">'
                . '<main class="max-w-md w-full bg-white border border-[#ddd7cb] rounded-2xl p-8 text-center shadow-sm">'
                . '<p class="text-xs font-semibold uppercase tracking-[0.2em] text-[#c47d3b]">Error 419</p>'
                . '<h1 class="mt-2 text-2xl font-semibold text-[#1f3a2e]">Invalid or Expired Security Token</h1>'
                . '<p class="mt-3 text-sm text-[#4a524d]">Your session token could not be verified. Please refresh the page and submit the form again.</p>'
                . '<a href="/" class="mt-6 inline-flex items-center justify-center rounded-lg bg-[#1f3a2e] px-5 py-2.5 text-sm font-medium text-white hover:bg-[#2e5241] transition">Return Home</a>'
                . '</main>'
                . '</body>'
                . '</html>';

            return false;
        }

        return true;
    }

    private function expectsJson(): bool
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        if (is_string($path) && str_starts_with($path, '/api/')) {
            return true;
        }

        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));

        return str_contains($accept, 'application/json');
    }
}
