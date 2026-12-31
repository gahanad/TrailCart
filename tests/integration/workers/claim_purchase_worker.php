<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__, 3);
require $projectRoot . '/vendor/autoload.php';
require dirname(__DIR__) . '/hydrate_env.php';

if (is_file($projectRoot . '/.env')) {
    Dotenv\Dotenv::createImmutable($projectRoot)->safeLoad();
}

$orderId = (int) ($argv[1] ?? 0);
$userId = (int) ($argv[2] ?? 0);

$dbConfig = require $projectRoot . '/config/database.php';
$pdo = TrailCart\Core\Database::connection($dbConfig);
$repo = new TrailCart\Repositories\OrderRepository($pdo);

$claimed = $repo->claimPurchaseAnalyticsEvent($orderId, $userId);
echo $claimed ? "CLAIMED=1\n" : "CLAIMED=0\n";
