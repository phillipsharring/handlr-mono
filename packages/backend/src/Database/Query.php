<?php

declare(strict_types=1);

namespace Handlr\Database;

use PDO;

abstract class Query
{
    public function __construct(
        protected DbInterface $db,
    ) {}

    /**
     * Execute SQL and return all rows as associative arrays.
     */
    protected function rows(string $sql, array $params = []): array
    {
        $stmt = $this->db->execute($sql, $params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Execute SQL and return the first row, or null if none.
     */
    protected function row(string $sql, array $params = []): ?array
    {
        $stmt = $this->db->execute($sql, $params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false ? $row : null;
    }

    /**
     * Execute SQL and return a single scalar value.
     */
    protected function scalar(string $sql, array $params = []): mixed
    {
        $stmt = $this->db->execute($sql, $params);
        return $stmt->fetchColumn();
    }

    /**
     * Count the rows a query returns.
     *
     * Pass the query you'd use to fetch the rows, not a COUNT(*) query. count()
     * wraps it: SELECT COUNT(*) FROM (<your query>) AS counted. That way one base
     * query can feed rows(), count() and exists(), and the three always agree:
     *
     *     private const POSTS = 'SELECT `id`, `name` FROM `posts` WHERE `user_id` = ?';
     *
     *     $this->rows(self::POSTS, [$userId]);    // the posts
     *     $this->count(self::POSTS, [$userId]);   // how many
     *     $this->exists(self::POSTS, [$userId]);  // any at all?
     *
     * Leave LIMIT/OFFSET off the base query (count() counts what the query returns,
     * so a LIMIT 10 caps the count at 10); add them where you fetch a page.
     *
     * Already wrote a COUNT(*) query? Run it with scalar().
     *
     * @throws DatabaseException when handed a SELECT COUNT(...) query, which would
     *                           count its own single row and return 1.
     */
    protected function count(string $sql, array $params = []): int
    {
        if (preg_match('/^\s*SELECT\s+COUNT\s*\(/i', $sql) === 1) {
            throw new DatabaseException(
                'count() got a SELECT COUNT(...) query. count() counts the rows a query returns, '
                . 'so it would count your one COUNT row and return 1. Pass the query itself '
                . '(e.g. "SELECT `id` FROM `posts` WHERE `user_id` = ?"), or run a COUNT query '
                . 'you wrote with scalar().'
            );
        }

        return (int) $this->scalar('SELECT COUNT(*) FROM (' . $this->asSubquery($sql) . ') AS counted', $params);
    }

    /**
     * Whether a query returns at least one row.
     *
     * Wraps the query: SELECT EXISTS(<your query>). The database stops at the first
     * row it finds. Works with a dedicated check (SELECT 1 FROM ... WHERE ...) or
     * the same base query you pass to rows() and count().
     */
    protected function exists(string $sql, array $params = []): bool
    {
        return (bool) $this->scalar('SELECT EXISTS(' . $this->asSubquery($sql) . ')', $params);
    }

    /**
     * Execute SQL and return a single column as a flat array.
     */
    protected function column(string $sql, array $params = []): array
    {
        $stmt = $this->db->execute($sql, $params);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * A query ready to sit inside parentheses: no surrounding whitespace, no trailing
     * semicolon (both are fine on their own, but break the wrapping SQL).
     */
    private function asSubquery(string $sql): string
    {
        return rtrim(trim($sql), "; \t\n\r");
    }

    protected function uuidToBin(string $uuid): string
    {
        return $this->db->uuidToBin($uuid);
    }

    protected function binToUuid(string $bin): string
    {
        return $this->db->binToUuid($bin);
    }
}
