<?php

declare(strict_types=1);

use Adbar\Dot;
use Handlr\Config\Config;
use Handlr\Database\Db;

/**
 * A Db on a real MySQL test database, for the tests in tests/Database.
 *
 * Read from HANDLR_TEST_DB_DSN (a server DSN with no dbname, e.g.
 * mysql:host=db;port=3306), HANDLR_TEST_DB_USER and HANDLR_TEST_DB_PASSWORD.
 * `make test-backend` sets them when the basic-services MySQL is running, and CI
 * runs a MySQL service. Without them the test is skipped, and says so. The
 * database is created if missing and emptied of tables first.
 */
function testDb(): Db
{
    $server = getenv('HANDLR_TEST_DB_DSN') ?: '';
    if ($server === '') {
        test()->markTestSkipped('No MySQL: set HANDLR_TEST_DB_DSN (make test-backend does when basic-services is up).');
    }

    $user = getenv('HANDLR_TEST_DB_USER') ?: 'root';
    $password = getenv('HANDLR_TEST_DB_PASSWORD') ?: '';
    $name = 'handlr_framework_test';

    $pdo = new PDO($server, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4");

    $db = new Db(new Config(new Dot(['database' => [
        'dsn' => rtrim($server, ';') . ";dbname={$name};charset=utf8mb4",
        'user' => $user,
        'password' => $password,
    ]])));

    $db->execute('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($db->execute('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $db->execute("DROP TABLE `{$table}`");
    }
    $db->execute('SET FOREIGN_KEY_CHECKS = 1');

    return $db;
}
