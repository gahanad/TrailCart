<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden: This script may only be run from the command line.';
    exit(1);
}

use Dotenv\Dotenv;
use TrailCart\Core\Database;
use TrailCart\Repositories\OrderRepository;
use TrailCart\Repositories\StockReservationRepository;
use TrailCart\Services\InventoryReservationService;

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

if (is_file($basePath . '/.env')) {
    Dotenv::createImmutable($basePath)->safeLoad();
} elseif (is_file(dirname($basePath) . '/.env')) {
    Dotenv::createImmutable(dirname($basePath))->safeLoad();
}

$appConfig = require $basePath . '/config/app.php';
date_default_timezone_set((string) $appConfig['timezone']);

try {
    $dbConfig = require $basePath . '/config/database.php';
    $pdo = Database::connect($dbConfig);

    $service = new InventoryReservationService(
        $pdo,
        new StockReservationRepository($pdo),
        new OrderRepository($pdo)
    );

    $summary = $service->expireDueReservations(100);

    $line = sprintf(
        "[%s] RESERVATION_EXPIRY processed_orders=%d expired_reservations=%d released_units=%d skipped_paid=%d errors=%d\n",
        date('Y-m-d H:i:s'),
        $summary['processed_orders'],
        $summary['expired_reservations'],
        $summary['released_units'],
        $summary['skipped_paid'],
        $summary['errors']
    );

    $logDir = $basePath . '/storage/logs';
    if (is_dir($logDir) && is_writable($logDir)) {
        @file_put_contents($logDir . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }

    fwrite(STDOUT, $line);
    exit($summary['errors'] > 0 ? 1 : 0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: Reservation expiry failed (' . $e->getCode() . ").\n");
    exit(1);
}
