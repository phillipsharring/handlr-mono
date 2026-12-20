<?php

declare(strict_types=1);

use Adbar\Dot;
use Handlr\Config\Config;
use Handlr\Database\Db;

function nestingDb(): Db
{
    $db = new Db(new Config(new Dot(['database' => ['dsn' => 'sqlite::memory:', 'user' => '', 'password' => '']])));
    $db->execute('CREATE TABLE t (v TEXT)');

    return $db;
}

function rowsIn(Db $db): array
{
    return $db->execute('SELECT v FROM t ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN);
}

it('rolls an inner transaction back to its savepoint and keeps the outer one going', function () {
    $db = nestingDb();

    $db->beginTransaction();
    $db->execute("INSERT INTO t VALUES ('outer')");
    $db->beginTransaction();
    $db->execute("INSERT INTO t VALUES ('inner')");
    expect($db->transactionDepth())->toBe(2);
    $db->rollBack();

    expect($db->inTransaction())->toBeTrue();
    expect(rowsIn($db))->toBe(['outer']);

    $db->commit();
    expect($db->inTransaction())->toBeFalse();
    expect($db->transactionDepth())->toBe(0);
    expect(rowsIn($db))->toBe(['outer']);
});

it('undoes a committed inner transaction when the outer one rolls back', function () {
    $db = nestingDb();

    $db->beginTransaction();
    $db->beginTransaction();
    $db->execute("INSERT INTO t VALUES ('inner')");
    $db->commit();
    expect(rowsIn($db))->toBe(['inner']);
    $db->rollBack();

    expect(rowsIn($db))->toBe([]);
});

it('behaves like a plain transaction when not nested, and refuses commit or rollback with none open', function () {
    $db = nestingDb();

    $db->beginTransaction();
    $db->execute("INSERT INTO t VALUES ('one')");
    $db->commit();
    expect(rowsIn($db))->toBe(['one']);

    expect(fn() => $db->commit())->toThrow(PDOException::class);
    expect(fn() => $db->rollBack())->toThrow(PDOException::class);
});
