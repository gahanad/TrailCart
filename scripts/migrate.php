<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden: Migrations may only be executed from the command line.';
    exit(1);
}

use TrailCart\Core\Database;
use TrailCart\Core\Env;
use TrailCart\Core\ErrorHandler;
use TrailCart\Core\MigrationRunner;

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

Env::load($basePath);
$appConfig = require $basePath . '/config/app.php';
date_default_timezone_set((string) $appConfig['timezone']);
ErrorHandler::register(($appConfig['debug'] ?? false) === true, $basePath . '/storage/logs/app.log');

$command = strtolower(trim((string) ($argv[1] ?? 'up')));
if (!in_array($command, ['up', 'status'], true)) {
    fwrite(STDERR, "Usage: php scripts/migrate.php [up|status]\n");
    exit(1);
}

try {
    $dbConfig = require $basePath . '/config/database.php';
    $dbName = trim((string) ($dbConfig['database'] ?? ''));

    if ($dbName === '') {
        fwrite(STDERR, "Error: DB_DATABASE is not configured. Check your environment or .env file.\n");
        exit(1);
    }

    $pdo = Database::connect($dbConfig);
    $activeDb = (string) ($pdo->query('SELECT DATABASE()')->fetchColumn() ?: '');
    if ($activeDb === '') {
        fwrite(STDERR, "Error: Connected to MySQL, but no database is selected.\n");
        exit(1);
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Error: Could not connect to the configured database (" . $e->getCode() . ").\n");
    exit(1);
}

$runner = new MigrationRunner($pdo, $basePath . '/database/migrations');

if ($command === 'status') {
    $status = $runner->getStatus();
    fwrite(STDOUT, "Database: {$status['database']}\n");
    fwrite(STDOUT, 'Tracker table (' . MigrationRunner::TRACKER_TABLE . '): ' . ($status['tracker_exists'] ? 'present' : 'not created yet') . "\n\n");

    if ($status['completed'] === []) {
        fwrite(STDOUT, "Completed migrations: (none)\n");
    } else {
        fwrite(STDOUT, "Completed migrations (" . count($status['completed']) . "):\n");
        foreach ($status['completed'] as $name => $executedAt) {
            fwrite(STDOUT, "  [DONE]    {$name}  ({$executedAt})\n");
        }
    }

    fwrite(STDOUT, "\n");

    if ($status['pending'] === []) {
        fwrite(STDOUT, "Pending migrations: (none)\n");
    } else {
        fwrite(STDOUT, "Pending migrations (" . count($status['pending']) . "):\n");
        foreach ($status['pending'] as $name) {
            fwrite(STDOUT, "  [PENDING] {$name}\n");
        }
    }

    exit(0);
}

fwrite(STDOUT, "Running migrations on database: {$activeDb}\n");
$before = $runner->getStatus();

$result = $runner->runPending();

foreach ($before['completed'] as $name => $_ts) {
    fwrite(STDOUT, "  [SKIP]    {$name} (already applied)\n");
}

foreach ($result['applied'] as $name) {
    fwrite(STDOUT, "  [APPLIED] {$name}\n");
}

if (!$result['ok'] && $result['failed'] !== null) {
    fwrite(STDERR, "  [FAIL]    {$result['failed']['migration']}\n");
    fwrite(STDERR, "Error: {$result['failed']['error']}\n");
    fwrite(STDERR, "Stopped safely. Failed migration was NOT recorded in " . MigrationRunner::TRACKER_TABLE . ".\n");
    exit(1);
}

if ($result['applied'] === []) {
    fwrite(STDOUT, "Nothing to migrate. All {$result['skipped']} migration(s) are already up to date.\n");
} else {
    fwrite(
        STDOUT,
        sprintf(
            "Done. Applied %d migration(s), skipped %d already-applied migration(s).\n",
            count($result['applied']),
            $result['skipped']
        )
    );
}

exit(0);
