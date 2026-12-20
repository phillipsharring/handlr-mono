<?php

declare(strict_types=1);

/**
 * Runs once before the suite: points the app at a test database and migrates it.
 *
 * The test database is the app's own name plus `_test`, on the same server, so
 * the suite can never touch real data. It's created if missing and rebuilt from
 * the migrations on every run (`fresh()`), which doubles as a check that they
 * still apply from zero. Each test then runs inside a transaction that's rolled
 * back (Tests\TestCase, $usesDatabase), so tests don't see each other's rows.
 *
 * The connection comes from DB_DSN / DB_USER / DB_PASSWORD in the environment
 * if set (a container's env), else from .env.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Handlr\Core\ServiceProviderRegistry;
use Handlr\Database\DbInterface;
use Handlr\Database\Migrations\MigrationRunner;

$fromFile = Dotenv\Dotenv::createArrayBacked(dirname(__DIR__))->safeLoad();
$setting = static fn(string $name): string => (string) (getenv($name) ?: ($fromFile[$name] ?? ''));

$dsn = $setting('DB_DSN');
if (preg_match('/dbname=([^;]+)/', $dsn, $match) !== 1) {
    fwrite(STDERR, "tests: DB_DSN needs a dbname (set it in .env or the environment). Got: '{$dsn}'\n");
    exit(1);
}
$testDb = $match[1] . '_test';

$_ENV['DB_DSN'] = str_replace("dbname={$match[1]}", "dbname={$testDb}", $dsn);
$_ENV['DB_USER'] = $setting('DB_USER');
$_ENV['DB_PASSWORD'] = $setting('DB_PASSWORD');
$_ENV['APP_ENV'] = 'testing';
$_ENV['MAIL_TRANSPORT'] = 'log';

// Create the database first, with no dbname in the DSN: the app's Db can't
// connect to one that doesn't exist yet.
$server = new PDO(
    preg_replace('/dbname=[^;]+;?/', '', $_ENV['DB_DSN']),
    $_ENV['DB_USER'],
    $_ENV['DB_PASSWORD'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);
$server->exec("CREATE DATABASE IF NOT EXISTS `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
$server = null;

require_once __DIR__ . '/../bootstrap.php';

$container = handlrApp()->container;
$paths = [dirname(__DIR__) . '/migrations'];
foreach ($container->get(ServiceProviderRegistry::class)->migrationPaths() as $path) {
    $paths[] = $path;
}

// The runner reports each migration; keep that out of the test output unless
// something fails.
ob_start();
try {
    (new MigrationRunner($container->get(DbInterface::class), $paths))->fresh();
    ob_end_clean();
} catch (Throwable $e) {
    fwrite(STDERR, (string) ob_get_clean());
    throw $e;
}
