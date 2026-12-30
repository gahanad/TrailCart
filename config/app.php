<?php

declare(strict_types=1);

return (static function (): array {
    $env = $_ENV['APP_ENV'] ?? $_SERVER['APP_ENV'] ?? 'production';
    $debugRaw = $_ENV['APP_DEBUG'] ?? $_SERVER['APP_DEBUG'] ?? 'false';
    $url = $_ENV['APP_URL'] ?? $_SERVER['APP_URL'] ?? 'http://localhost';

    return [
        'name' => 'TrailCart',
        'env' => (string) $env,
        'debug' => filter_var($debugRaw, FILTER_VALIDATE_BOOLEAN),
        'url' => rtrim((string) $url, '/'),
        'timezone' => 'Asia/Kolkata',
        'currency' => 'INR',
    ];
})();
