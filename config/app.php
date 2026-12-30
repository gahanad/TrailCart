<?php

declare(strict_types=1);

use TrailCart\Core\Env;

return (static function (): array {
    $env = Env::get('APP_ENV', 'production') ?? 'production';
    $url = Env::get('APP_URL', 'http://localhost') ?? 'http://localhost';

    return [
        'name' => 'TrailCart',
        'env' => $env,
        'debug' => Env::bool('APP_DEBUG', false),
        'url' => rtrim($url, '/'),
        'force_https' => Env::bool('FORCE_HTTPS', false),
        'trusted_proxies' => Env::list('TRUSTED_PROXIES'),
        'timezone' => 'Asia/Kolkata',
        'currency' => 'INR',
    ];
})();
