<?php

declare(strict_types=1);

/**
 * Initializes an isolated disposable test database from scratch using
 * TrailCart\Core\MigrationRunner (migrations 001-006) and 001_seed_initial_data.sql.
 */

use TrailCart\Core\Env;
use TrailCart\Core\MigrationRunner;

$projectRoot = dirname(__DIR__, 2);
require $projectRoot . '/vendor/autoload.php';
require __DIR__ . '/hydrate_env.php';

Env::load($projectRoot);

$host = (string) (Env::get('DB_HOST', '127.0.0.1') ?? '127.0.0.1');
$port = (int) (Env::get('DB_PORT', '3306') ?? 3306);
$database = (string) (Env::get('DB_DATABASE', 'trailcart_test') ?? 'trailcart_test');
$username = (string) (Env::get('DB_USERNAME', 'root') ?? 'root');
$password = (string) (Env::get('DB_PASSWORD', '') ?? '');

if ($database === '' || preg_match('/^[a-zA-Z0-9_]+$/', $database) !== 1) {
    fwrite(STDERR, "Invalid DB_DATABASE name.\n");
    exit(1);
}

// Safety guard: refuse to reset/seed the primary `trailcart` database from this CI helper.
if (strtolower($database) === 'trailcart' && getenv('TRAILCART_ALLOW_PRIMARY_DB_INIT') !== '1') {
    fwrite(STDERR, "Refusing to run test DB setup against 'trailcart'. Set DB_DATABASE=trailcart_test.\n");
    exit(1);
}

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci',
];

$serverPdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $username, $password, $options);
$serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$serverPdo = null;

$pdo = new PDO("mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4", $username, $password, $options);

echo "Setting up isolated test database: {$database}\n";

// Reset tables cleanly if setup_test_db.php is re-run on an existing disposable test DB
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$existingTables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
foreach ($existingTables as $table) {
    $pdo->exec("DROP TABLE IF EXISTS `{$table}`");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$runner = new MigrationRunner($pdo, $projectRoot . '/database/migrations');
$result = $runner->runPending();

foreach ($result['applied'] as $name) {
    echo "  [MIGRATION] {$name}\n";
}

if (!$result['ok']) {
    $err = $result['failed'] ?? ['migration' => 'unknown', 'error' => 'unknown'];
    fwrite(STDERR, "Migration failed ({$err['migration']}): {$err['error']}\n");
    exit(1);
}

$seedFile = $projectRoot . '/database/seeds/001_seed_initial_data.sql';
if (is_file($seedFile)) {
    $sql = (string) file_get_contents($seedFile);
    $statements = MigrationRunner::splitStatements($sql);
    foreach ($statements as $stmt) {
        $pdo->exec($stmt);
    }
    echo '  [SEED] ' . basename($seedFile) . ' (' . count($statements) . " statements)\n";
}

$counts = [
    'tables' => (int) $pdo->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetchColumn(),
    'migrations' => (int) $pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn(),
    'products' => (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn(),
    'variants' => (int) $pdo->query('SELECT COUNT(*) FROM product_variants')->fetchColumn(),
    'users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
];

echo sprintf(
    "Test DB ready: tables=%d, migrations=%d, products=%d, variants=%d, users=%d\n",
    $counts['tables'],
    $counts['migrations'],
    $counts['products'],
    $counts['variants'],
    $counts['users']
);
