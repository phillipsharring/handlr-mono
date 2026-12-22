<?php

declare(strict_types=1);

use Handlr\Database\Migrations\BaseMigration;

/**
 * The app's `users` table, barebones: it's the app's, and the app adds its own
 * columns to it. handlr-module-auth's migrations add the sign-in columns (name,
 * email, password and the rest) after this one runs.
 */
class Migration_20250826000500_CreateUsersTable extends BaseMigration
{
    public function up(): void
    {
        $this->db->execute(<<<'SQL'
            CREATE TABLE `users` (
                `id` BINARY(16) NOT NULL PRIMARY KEY,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB
            DEFAULT CHARSET=utf8mb4
            COLLATE=utf8mb4_0900_ai_ci
        SQL);
    }
}
