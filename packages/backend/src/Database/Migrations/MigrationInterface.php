<?php

declare(strict_types=1);

namespace Handlr\Database\Migrations;

/**
 * Contract for database migrations.
 *
 * Migrations modify the database schema. Each one has an `up()` method that
 * applies its change. There's no `down()`: migrations only go forward.
 *
 * @see BaseMigration For a base class with helper methods
 */
interface MigrationInterface
{
    /** Apply the migration (create tables, add columns, etc.) */
    public function up(): void;
}
