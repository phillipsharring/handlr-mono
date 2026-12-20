<?php

declare(strict_types=1);

use Handlr\Database\Db;
use Handlr\Database\Migrations\BaseMigration;

/** A migration whose helpers a test can call directly. */
final class MigrationHelpersProbe extends BaseMigration
{
    public function up(): void {}

    public function __call(string $method, array $args): mixed
    {
        return $this->{$method}(...$args);
    }
}

function migrationProbe(Db $db): MigrationHelpersProbe
{
    $db->execute('CREATE TABLE `users` (`id` INT PRIMARY KEY, `email` VARCHAR(255) NOT NULL)');

    return new MigrationHelpersProbe($db);
}

it('adds a missing column once, then leaves it alone', function () {
    $m = migrationProbe(testDb());

    expect($m->ensureColumn('users', 'blocked_at', 'DATETIME NULL DEFAULT NULL'))->toBeTrue();
    expect($m->columnExists('users', 'blocked_at'))->toBeTrue();
    expect($m->ensureColumn('users', 'blocked_at', 'DATETIME NULL DEFAULT NULL'))->toBeFalse();
    expect($m->ensureColumn('users', 'email', 'VARCHAR(255) NOT NULL'))->toBeFalse();
});

it('adds a missing index, unique or composite, once', function () {
    $m = migrationProbe(testDb());
    $m->ensureColumn('users', 'created_at', 'DATETIME NULL');

    expect($m->ensureIndex('users', 'idx_users_email', 'email', unique: true))->toBeTrue();
    expect($m->ensureIndex('users', 'idx_users_email', 'email', unique: true))->toBeFalse();
    expect($m->ensureIndex('users', 'idx_users_email_created', ['email', 'created_at']))->toBeTrue();
    expect($m->indexExists('users', 'idx_users_email_created'))->toBeTrue();
    expect($m->indexExists('users', 'idx_nope'))->toBeFalse();
});

it('refuses names that are not plain identifiers, before touching the database', function () {
    $m = new MigrationHelpersProbe(new Db(new Handlr\Config\Config(new Adbar\Dot([
        'database' => ['dsn' => 'sqlite::memory:', 'user' => '', 'password' => ''],
    ]))));

    expect(fn() => $m->ensureColumn('users`; DROP TABLE x; --', 'c', 'INT'))->toThrow(InvalidArgumentException::class);
    expect(fn() => $m->ensureColumn('users', 'bad name', 'INT'))->toThrow(InvalidArgumentException::class);
    expect(fn() => $m->ensureIndex('users', 'idx', []))->toThrow(InvalidArgumentException::class, 'at least one column');
    expect(fn() => $m->ensureIndex('users', 'idx', ['ok', 'not ok']))->toThrow(InvalidArgumentException::class);
});
