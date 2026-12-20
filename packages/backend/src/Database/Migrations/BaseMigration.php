<?php

declare(strict_types=1);

namespace Handlr\Database\Migrations;

use Handlr\Database\Db;

/**
 * Base class for database migrations with helper methods.
 *
 * Extend this class when creating migrations. Use `$this->exec()` for SQL
 * statements and the helper methods to check schema state. Migrations only go
 * forward, so there's no down(): change a shipped schema with a new migration.
 *
 * ## Example Migration
 *
 * ```php
 * class Migration_20250101120000_CreateUsersTable extends BaseMigration
 * {
 *     public function up(): void
 *     {
 *         $this->exec("
 *             CREATE TABLE users (
 *                 id CHAR(36) PRIMARY KEY,
 *                 email VARCHAR(255) NOT NULL UNIQUE,
 *                 name VARCHAR(100) NOT NULL,
 *                 created_at DATETIME DEFAULT CURRENT_TIMESTAMP
 *             )
 *         ");
 *     }
 * }
 * ```
 *
 * ## Helper Methods
 *
 * - `tableExists($table)` - Check if a table exists
 * - `columnExists($table, $column)` - Check if a column exists
 * - `indexExists($table, $index)` - Check if an index exists
 */
abstract class BaseMigration implements MigrationInterface
{
    protected Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    abstract public function up(): void;

    /** Execute a raw SQL statement */
    protected function exec(string $sql): void
    {
        $this->db->execute($sql);
    }

    /** Check if a table exists in the current database */
    protected function tableExists(string $table): bool
    {
        $stmt = $this->db->execute("SHOW TABLES LIKE :t", [':t' => $table]);
        return (bool) $stmt->fetchColumn();
    }

    /** Check if a column exists in a table */
    protected function columnExists(string $table, string $column): bool
    {
        $stmt = $this->db->execute(
            "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :t
               AND COLUMN_NAME = :c",
            [':t' => $table, ':c' => $column]
        );
        return (bool) $stmt->fetchColumn();
    }

    /** Check if an index exists on a table */
    protected function indexExists(string $table, string $index): bool
    {
        // A table name can't be a bound parameter (`SHOW INDEX FROM :t` fails),
        // so ask INFORMATION_SCHEMA, the same way columnExists() does.
        $stmt = $this->db->execute(
            "SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :t
               AND INDEX_NAME = :k
             LIMIT 1",
            [':t' => $table, ':k' => $index]
        );
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Add a column if the table doesn't have it yet. Returns whether it added one.
     *
     * For migrations that must run on a database that may already have part of
     * the schema (a module adopting an app's existing users table): "add what's
     * missing, never assume". It checks only that the column exists, not that
     * its type matches `$definition`.
     *
     * @param string $definition Everything after the column name, as in
     *     `ALTER TABLE ... ADD COLUMN name <definition>`: `'DATETIME NULL DEFAULT NULL AFTER `email`'`
     *
     * @example
     *     $this->ensureColumn('users', 'blocked_at', 'DATETIME NULL DEFAULT NULL');
     */
    protected function ensureColumn(string $table, string $column, string $definition): bool
    {
        $this->assertIdentifier($table);
        $this->assertIdentifier($column);

        if ($this->columnExists($table, $column)) {
            return false;
        }

        $this->db->execute("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");

        return true;
    }

    /**
     * Add an index if the table doesn't have one by that name. Returns whether it added one.
     *
     * Like ensureColumn(), it checks the name only, not which columns the
     * existing index covers.
     *
     * @param string|list<string> $columns One column or several, in index order
     *
     * @example
     *     $this->ensureIndex('users', 'idx_users_email', 'email', unique: true);
     *     $this->ensureIndex('sessions', 'idx_sessions_user', ['user_id', 'access']);
     */
    protected function ensureIndex(string $table, string $index, string|array $columns, bool $unique = false): bool
    {
        $this->assertIdentifier($table);
        $this->assertIdentifier($index);

        $columns = (array) $columns;
        if ($columns === []) {
            throw new \InvalidArgumentException("Index '{$index}' needs at least one column.");
        }
        foreach ($columns as $column) {
            $this->assertIdentifier($column);
        }

        if ($this->indexExists($table, $index)) {
            return false;
        }

        $list = implode(', ', array_map(static fn(string $c): string => "`{$c}`", $columns));
        $kind = $unique ? 'UNIQUE INDEX' : 'INDEX';
        $this->db->execute("ALTER TABLE `{$table}` ADD {$kind} `{$index}` ({$list})");

        return true;
    }

    /** Table, column and index names go into SQL as-is, so only plain identifiers are allowed. */
    private function assertIdentifier(string $name): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $name) !== 1) {
            throw new \InvalidArgumentException("'{$name}' is not a plain table, column or index name.");
        }
    }
}
