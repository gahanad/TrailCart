<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use TrailCart\Core\Router;
use TrailCart\Core\Session;

$basePath = dirname(__DIR__);

require $basePath . '/vendor/autoload.php';

$dotenv = Dotenv::createImmutable($basePath);
$dotenv->safeLoad();

$appConfig = require $basePath . '/config/app.php';

date_default_timezone_set((string) $appConfig['timezone']);

if ($appConfig['debug'] === true) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
}

// Baseline HTTP security headers
header_remove('X-Powered-By');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header(
    "Content-Security-Policy: default-src 'self'; "
    . "script-src 'self' https://cdn.tailwindcss.com 'unsafe-inline'; "
    . "style-src 'self' https://fonts.googleapis.com 'unsafe-inline'; "
    . "font-src 'self' https://fonts.gstatic.com; "
    . "img-src 'self' data:; "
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
