<?php

declare(strict_types=1);

// Portable auto_prepend_file used by integration test built-in PHP servers.
// Hydrates OS environment variables BEFORE loading trailcart/.env so CI/test
// overrides (e.g. DB_DATABASE=trailcart_test) always take precedence cleanly.
$projectRoot = dirname(__DIR__, 2);
require $projectRoot . '/vendor/autoload.php';
require __DIR__ . '/hydrate_env.php';

if (is_file($projectRoot . '/.env')) {
    Dotenv\Dotenv::createImmutable($projectRoot)->safeLoad();
}
