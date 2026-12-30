<?php

declare(strict_types=1);

/**
 * Initializes an isolated test database from scratch using migrations 001-006
 * and seed data 001_seed_initial_data.sql.
 *
 * Strips hardcoded `CREATE DATABASE trailcart` / `USE trailcart` directives
 * in memory so production SQL files stay untouched and CI never touches `trailcart`.
 */

$projectRoot = dirname(__DIR__, 2);
require $projectRoot . '/vendor/autoload.php';
require __DIR__ . '/hydrate_env.php';

if (is_file($projectRoot . '/.env')) {
    Dotenv\Dotenv::createImmutable($projectRoot)->safeLoad();
}

$host = (string) ($_ENV['DB_HOST'] ?? $_SERVER['DB_HOST'] ?? getenv('DB_HOST') ?: '127.0.0.1');
$port = (int) ($_ENV['DB_PORT'] ?? $_SERVER['DB_PORT'] ?? getenv('DB_PORT') ?: 3306);
$database = (string) ($_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: 'trailcart_test');
$username = (string) ($_ENV['DB_USERNAME'] ?? $_SERVER['DB_USERNAME'] ?? getenv('DB_USERNAME') ?: 'root');
$password = (string) ($_ENV['DB_PASSWORD'] ?? $_SERVER['DB_PASSWORD'] ?? getenv('DB_PASSWORD') ?: '');

if ($database === '' || preg_match('/^[a-zA-Z0-9_]+$/', $database) !== 1) {
    fwrite(STDERR, "Invalid DB_DATABASE name.\n");
    exit(1);
}

// Safety guard: refuse to initialize/seed the primary `trailcart` database from this CI helper.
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

/**
 * Splits a SQL script into individual statements after stripping line comments
 * and hardcoded `CREATE DATABASE trailcart` / `USE trailcart` clauses.
 *
 * @return list<string>
 */
function parseSqlStatements(string $sql): array
{
    $lines = [];
    foreach (preg_split('/\r\n|\r|\n/', $sql) ?: [] as $line) {
        $trimmed = ltrim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--')) {
            continue;
        }
        $lines[] = $line;
    }

    $cleaned = implode("\n", $lines);
    $cleaned = (string) preg_replace('/CREATE\s+DATABASE\s+IF\s+NOT\s+EXISTS\s+`?trailcart`?[^;]*;/is', '', $cleaned);
    $cleaned = (string) preg_replace('/USE\s+`?trailcart`?\s*;/is', '', $cleaned);

    $statements = [];
    foreach (explode(';', $cleaned) as $stmt) {
        $s = trim($stmt);
        if ($s !== '') {
            $statements[] = $s;
        }
    }

    return $statements;
}

$migrationsDir = $projectRoot . '/database/migrations';
$migrationFiles = glob($migrationsDir . '/*.sql') ?: [];
sort($migrationFiles);

echo "Setting up isolated test database: {$database}\n";

// Reset tables cleanly if setup_test_db.php is re-run on an existing test database
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$existingTables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
foreach ($existingTables as $table) {
    $pdo->exec("DROP TABLE IF EXISTS `{$table}`");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

foreach ($migrationFiles as $file) {
    $sql = (string) file_get_contents($file);
    $statements = parseSqlStatements($sql);
    foreach ($statements as $stmt) {
        $pdo->exec($stmt);
    }
    echo '  [MIGRATION] ' . basename($file) . ' (' . count($statements) . " statements)\n";
}

$seedFile = $projectRoot . '/database/seeds/001_seed_initial_data.sql';
if (is_file($seedFile)) {
    $sql = (string) file_get_contents($seedFile);
    $statements = parseSqlStatements($sql);
    foreach ($statements as $stmt) {
        $pdo->exec($stmt);
    }
    echo '  [SEED] ' . basename($seedFile) . ' (' . count($statements) . " statements)\n";
}

$counts = [
    'tables' => (int) $pdo->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetchColumn(),
    'products' => (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn(),
    'variants' => (int) $pdo->query('SELECT COUNT(*) FROM product_variants')->fetchColumn(),
    'users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
];

echo sprintf(
    "Test DB ready: tables=%d, products=%d, variants=%d, users=%d\n",
    $counts['tables'],
    $counts['products'],
    $counts['variants'],
    $counts['users']
);
