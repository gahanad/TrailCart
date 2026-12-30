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

use TrailCart\Core\Env;
use TrailCart\Core\ErrorHandler;
use TrailCart\Core\Router;
use TrailCart\Core\Session;

$basePath = dirname(__DIR__);

require $basePath . '/vendor/autoload.php';

Env::load($basePath);

$appConfig = require $basePath . '/config/app.php';
$analyticsConfig = require $basePath . '/config/analytics.php';

date_default_timezone_set((string) $appConfig['timezone']);

$debugMode = ($appConfig['debug'] ?? false) === true;
if ($debugMode) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
}

ErrorHandler::register($debugMode, $basePath . '/storage/logs/app.log', $basePath . '/public/views/errors/500.php');

// Trusted reverse-proxy-aware HTTPS detection
$trustedProxies = is_array($appConfig['trusted_proxies'] ?? null) ? $appConfig['trusted_proxies'] : [];
$isHttps = Session::isHttps($trustedProxies);

// Safe HTTP-to-HTTPS redirect (never forced in local development)
$forceHttps = ($appConfig['force_https'] ?? false) === true;
if (!$isHttps && $forceHttps && PHP_SAPI !== 'cli') {
    $rawHost = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    // Guard against Host header injection by permitting only safe host[:port] values
    if ($rawHost !== '' && preg_match('/^(\[[0-9a-fA-F:]+\]|[a-zA-Z0-9.-]+)(:\d{1,5})?$/', $rawHost) === 1) {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        if (!str_starts_with($uri, '/')) {
            $uri = '/';
        }
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $redirectCode = in_array($method, ['GET', 'HEAD'], true) ? 301 : 308;
        header('Location: https://' . $rawHost . $uri, true, $redirectCode);
        exit;
    }
}

// Baseline HTTP security headers (strict CSP using local CSS, no script 'unsafe-inline')
$ga4Enabled = ($analyticsConfig['enabled'] ?? false) === true;
$requestPathForCsp = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
// Razorpay Checkout JS injects runtime inline <style> tags when opening its payment modal.
$needsInlineStyleForRazorpay = $requestPathForCsp === '/checkout' || str_starts_with($requestPathForCsp, '/orders/');

$scriptSrc = "script-src 'self' https://checkout.razorpay.com"
    . ($ga4Enabled ? ' https://www.googletagmanager.com' : '')
    . '; ';
$styleSrc = "style-src 'self' https://fonts.googleapis.com"
    . ($needsInlineStyleForRazorpay ? " 'unsafe-inline'" : '')
    . '; ';
$connectSrc = "connect-src 'self' https://api.razorpay.com https://checkout.razorpay.com https://lumberjack.razorpay.com"
    . ($ga4Enabled ? ' https://www.google-analytics.com https://*.google-analytics.com https://region1.google-analytics.com https://www.googletagmanager.com' : '')
    . '; ';

header_remove('X-Powered-By');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if ($isHttps) {
    // Deliberately omits includeSubDomains and preload until explicitly justified by deployment topology.
    header('Strict-Transport-Security: max-age=31536000');
}
header(
    "Content-Security-Policy: default-src 'self'; "
    . $scriptSrc
    . $styleSrc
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
