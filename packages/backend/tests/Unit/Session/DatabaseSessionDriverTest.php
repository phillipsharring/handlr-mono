<?php

declare(strict_types=1);

use Handlr\Database\Db;
use Handlr\Session\DatabaseSessionDriver;

it('implements the session interfaces PHP 8.6 expects', function () {
    $driver = new DatabaseSessionDriver($this->createMock(Db::class));

    expect($driver)
        ->toBeInstanceOf(SessionHandlerInterface::class)
        ->toBeInstanceOf(SessionIdInterface::class)
        ->toBeInstanceOf(SessionUpdateTimestampHandlerInterface::class);
});

it('creates 32-character hex session ids that fit the id column', function () {
    $driver = new DatabaseSessionDriver($this->createMock(Db::class));

    $first = $driver->create_sid();
    $second = $driver->create_sid();

    expect($first)->toMatch('/^[0-9a-f]{32}$/');
    expect($second)->not->toBe($first);
});

it('validates an id only when a session row exists', function (array|false $row, bool $valid) {
    $db = $this->createMock(Db::class);
    $stmt = $this->createMock(PDOStatement::class);

    $db->expects($this->once())
        ->method('execute')
        ->with($this->stringContains('SELECT 1 FROM `sessions` WHERE `id` = :id'), [':id' => 'abc'])
        ->willReturn($stmt);
    $stmt->method('fetch')->willReturn($row);

    expect((new DatabaseSessionDriver($db))->validateId('abc'))->toBe($valid);
})->with([
    'a known id' => [['1' => 1], true],
    'an unknown id' => [false, false],
]);

it('updateTimestamp only bumps the access time', function () {
    $db = $this->createMock(Db::class);
    $stmt = $this->createMock(PDOStatement::class);

    $db->expects($this->once())
        ->method('execute')
        ->with(
            $this->stringContains('UPDATE `sessions` SET `access` = :access WHERE `id` = :id'),
            $this->callback(fn (array $p) => $p[':id'] === 'abc' && abs($p[':access'] - time()) <= 2),
        )
        ->willReturn($stmt);

    expect((new DatabaseSessionDriver($db))->updateTimestamp('abc', 'unchanged data'))->toBeTrue();
});
