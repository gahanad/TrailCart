<?php

declare(strict_types=1);

namespace TrailCart\Core;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Deterministic, portable SQL migration runner tracked via `schema_migrations`.
 *
 * Always executes against the database already selected by the supplied PDO
 * connection. Never drops, creates, or resets databases automatically.
 */
final class MigrationRunner
{
    public const TRACKER_TABLE = 'schema_migrations';

    private readonly string $migrationsDir;

    public function __construct(
        private readonly PDO $db,
        ?string $migrationsDir = null
    ) {
        $this->migrationsDir = $migrationsDir ?? (dirname(__DIR__, 2) . '/database/migrations');
    }

    public function ensureTrackerTable(): void
    {
        $sql = sprintf(
            'CREATE TABLE IF NOT EXISTS `%s` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `migration` VARCHAR(255) NOT NULL,
                `executed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_schema_migrations_migration` (`migration`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            self::TRACKER_TABLE
        );

        $this->db->exec($sql);
    }

    public function trackerTableExists(): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name'
        );
        $stmt->execute(['table_name' => self::TRACKER_TABLE]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Returns all migration filenames in deterministic ascending order.
     *
     * @return list<string>
     */
    public function discoverMigrations(): array
    {
        if (!is_dir($this->migrationsDir)) {
            throw new RuntimeException("Migrations directory not found: {$this->migrationsDir}");
        }

        $paths = glob($this->migrationsDir . '/*.sql') ?: [];
        $names = array_map('basename', $paths);
        sort($names, SORT_STRING);

        return array_values($names);
    }

    /**
     * Returns completed migrations mapped as [filename => executed_at].
     * Does not create `schema_migrations` when checking read-only status.
     *
     * @return array<string, string>
     */
    public function getCompleted(): array
    {
        if (!$this->trackerTableExists()) {
            return [];
        }

        $stmt = $this->db->query(
            sprintf('SELECT `migration`, `executed_at` FROM `%s` ORDER BY `migration` ASC', self::TRACKER_TABLE)
        );

        $completed = [];
        foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
            $completed[(string) $row['migration']] = (string) $row['executed_at'];
        }

        return $completed;
    }

    /**
     * @return array{database: string, tracker_exists: bool, completed: array<string, string>, pending: list<string>}
     */
    public function getStatus(): array
    {
        $database = (string) ($this->db->query('SELECT DATABASE()')->fetchColumn() ?: '');
        $trackerExists = $this->trackerTableExists();
        $completed = $trackerExists ? $this->getCompleted() : [];
        $discovered = $this->discoverMigrations();

        $pending = [];
        foreach ($discovered as $filename) {
            if (!array_key_exists($filename, $completed)) {
                $pending[] = $filename;
            }
        }

        return [
            'database' => $database,
            'tracker_exists' => $trackerExists,
            'completed' => $completed,
            'pending' => $pending,
        ];
    }

    /**
     * Executes all pending migrations in deterministic order.
     * Stops immediately on failure and records a migration ONLY after all
     * statements in that file succeed.
     *
     * @return array{
     *     ok: bool,
     *     database: string,
     *     applied: list<string>,
     *     skipped: int,
     *     failed: array{migration: string, error: string}|null
     * }
     */
    public function runPending(): array
    {
        $database = (string) ($this->db->query('SELECT DATABASE()')->fetchColumn() ?: '');
        if ($database === '') {
            return [
                'ok' => false,
                'database' => '',
                'applied' => [],
                'skipped' => 0,
                'failed' => [
                    'migration' => '(connection)',
                    'error' => 'No database selected on the configured PDO connection.',
                ],
            ];
        }

        $this->ensureTrackerTable();
        $completed = $this->getCompleted();
        $discovered = $this->discoverMigrations();

        $applied = [];
        $skipped = 0;

        $recordStmt = $this->db->prepare(
            sprintf('INSERT INTO `%s` (`migration`) VALUES (:migration)', self::TRACKER_TABLE)
        );

        foreach ($discovered as $filename) {
            if (array_key_exists($filename, $completed)) {
                $skipped++;
                continue;
            }

            $fullPath = $this->migrationsDir . '/' . $filename;
            $sql = file_get_contents($fullPath);
            if ($sql === false) {
                return [
                    'ok' => false,
                    'database' => $database,
                    'applied' => $applied,
                    'skipped' => $skipped,
                    'failed' => [
                        'migration' => $filename,
                        'error' => 'Could not read migration file.',
                    ],
                ];
            }

            try {
                $statements = self::splitStatements($sql);
                foreach ($statements as $statement) {
                    $this->db->exec($statement);
                }

                // Record completion ONLY after every statement in this migration succeeded.
                $recordStmt->execute(['migration' => $filename]);
                $applied[] = $filename;
            } catch (Throwable $e) {
                $code = (string) $e->getCode();
                $safeMessage = self::redactSecrets($e->getMessage());

                return [
                    'ok' => false,
                    'database' => $database,
                    'applied' => $applied,
                    'skipped' => $skipped,
                    'failed' => [
                        'migration' => $filename,
                        'error' => ($code !== '' ? "[SQLSTATE {$code}] " : '') . $safeMessage,
                    ],
                ];
            }
        }

        return [
            'ok' => true,
            'database' => $database,
            'applied' => $applied,
            'skipped' => $skipped,
            'failed' => null,
        ];
    }

    /**
     * Splits a SQL script into executable statements, ignoring `--` line comments
     * and preserving semicolons inside single-quoted, double-quoted, or backtick literals.
     *
     * @return list<string>
     */
    public static function splitStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $length = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $inLineComment = false;

        for ($i = 0; $i < $length; $i++) {
            $ch = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($ch === "\n") {
                    $inLineComment = false;
                    $buffer .= $ch;
                }
                continue;
            }

            if (!$inSingle && !$inDouble && !$inBacktick) {
                if ($ch === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2]))) {
                    $inLineComment = true;
                    $i++;
                    continue;
                }
                if ($ch === ';') {
                    $trimmed = trim($buffer);
                    if ($trimmed !== '') {
                        $statements[] = $trimmed;
                    }
                    $buffer = '';
                    continue;
                }
            }

            if ($ch === '\\' && ($inSingle || $inDouble) && $i + 1 < $length) {
                $buffer .= $ch . $next;
                $i++;
                continue;
            }

            if ($ch === "'" && !$inDouble && !$inBacktick) {
                $inSingle = !$inSingle;
            } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
                $inDouble = !$inDouble;
            } elseif ($ch === '`' && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
            }

            $buffer .= $ch;
        }

        $trailing = trim($buffer);
        if ($trailing !== '') {
            $statements[] = $trailing;
        }

        return $statements;
    }

    private static function redactSecrets(string $message): string
    {
        $sanitized = $message;
        foreach (Env::configuredSecrets() as $secret) {
            $sanitized = str_replace($secret, '[REDACTED]', $sanitized);
        }

        return $sanitized;
    }
}
