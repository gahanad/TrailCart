<?php

declare(strict_types=1);

return (static function (): array {
    $host = $_ENV['DB_HOST'] ?? $_SERVER['DB_HOST'] ?? '127.0.0.1';
    $port = $_ENV['DB_PORT'] ?? $_SERVER['DB_PORT'] ?? '3306';
    $database = $_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? 'trailcart';
    $username = $_ENV['DB_USERNAME'] ?? $_SERVER['DB_USERNAME'] ?? '';
    $password = $_ENV['DB_PASSWORD'] ?? $_SERVER['DB_PASSWORD'] ?? '';

    return [
        'driver' => 'mysql',
        'host' => (string) $host,
        'port' => (int) $port,
        'database' => (string) $database,
        'username' => (string) $username,
        'password' => (string) $password,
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
