<?php

declare(strict_types=1);

// Allow PHP's built-in development server (when started with public/index.php
// as the router script) to serve existing public static assets directly.
// Apache continues to use public/.htaccess unaffected.
if (PHP_SAPI === 'cli-server') {
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

    if (is_string($requestPath) && $requestPath !== '/' && $requestPath !== '') {
        $decodedPath = rawurldecode($requestPath);
        $publicRoot = realpath(__DIR__);
        $candidate = $publicRoot !== false ? realpath($publicRoot . $decodedPath) : false;

        $isDotPath = preg_match('#(^|/)\.#', $decodedPath) === 1;
        $isViewsPath = str_starts_with($decodedPath, '/views/') || $decodedPath === '/views';
        $isPhpFile = strtolower(pathinfo($decodedPath, PATHINFO_EXTENSION)) === 'php';

        if (
            $publicRoot !== false
            && $candidate !== false
            && str_starts_with($candidate, $publicRoot . DIRECTORY_SEPARATOR)
            && is_file($candidate)
            && !$isDotPath
            && !$isViewsPath
            && !$isPhpFile
        ) {
            return false;
        }
    }
}

use Dotenv\Dotenv;
use TrailCart\Core\Router;
use TrailCart\Core\Session;

$basePath = dirname(__DIR__);

require $basePath . '/vendor/autoload.php';

$dotenv = Dotenv::createImmutable($basePath);
$dotenv->safeLoad();

$appConfig = require $basePath . '/config/app.php';
$analyticsConfig = require $basePath . '/config/analytics.php';

date_default_timezone_set((string) $appConfig['timezone']);

if ($appConfig['debug'] === true) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
}

// Baseline HTTP security headers (expand CSP strictly when GA4 is configured)
$ga4Enabled = ($analyticsConfig['enabled'] ?? false) === true;
$scriptSrc = "script-src 'self' https://cdn.tailwindcss.com https://checkout.razorpay.com"
    . ($ga4Enabled ? ' https://www.googletagmanager.com' : '')
    . " 'unsafe-inline'; ";
$connectSrc = "connect-src 'self' https://api.razorpay.com https://checkout.razorpay.com https://lumberjack.razorpay.com"
    . ($ga4Enabled ? ' https://www.google-analytics.com https://*.google-analytics.com https://region1.google-analytics.com https://www.googletagmanager.com' : '')
    . '; ';

header_remove('X-Powered-By');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header(
    "Content-Security-Policy: default-src 'self'; "
    . $scriptSrc
    . "style-src 'self' https://fonts.googleapis.com 'unsafe-inline'; "
    . "font-src 'self' https://fonts.gstatic.com; "
    . "img-src 'self' data: https:; "
    . "frame-src https://api.razorpay.com https://checkout.razorpay.com; "
    . $connectSrc
    . "form-action 'self'; "
    . "frame-ancestors 'none'; "
    . "base-uri 'self'"
);

Session::start();

$router = new Router();

require $basePath . '/routes/web.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';

$router->dispatch($method, $requestUri);
