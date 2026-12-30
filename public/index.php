<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use TrailCart\Core\Router;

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

$router = new Router();

require $basePath . '/routes/web.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';

$router->dispatch($method, $requestUri);
