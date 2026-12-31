<?php

declare(strict_types=1);

use TrailCart\Core\Env;

return (static function (): array {
    $host = Env::get('DB_HOST', '127.0.0.1') ?? '127.0.0.1';
    $port = Env::get('DB_PORT', '3306') ?? '3306';
    $database = Env::get('DB_DATABASE', 'trailcart') ?? 'trailcart';
    $username = Env::get('DB_USERNAME', '') ?? '';
    $password = Env::get('DB_PASSWORD', '') ?? '';

    return [
        'driver' => 'mysql',
        'host' => $host,
        'port' => (int) $port,
        'database' => $database,
        'username' => $username,
        'password' => $password,
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'options' => [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci',
        ],
    ];
})();
