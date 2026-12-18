<?php

declare(strict_types=1);

use Handlr\Database\Record;
use Handlr\Database\Table;
use Handlr\RecordLoading\RecordNotFound;
use Handlr\RecordLoading\TableRecordLoader;

// ── Fixtures ──

class LoaderFakeRecord extends Record {}

/**
 * @extends Table<LoaderFakeRecord>
 */
class LoaderFakeTable extends Table
{
    protected string $tableName = 'fakes';
    protected string $recordClass = LoaderFakeRecord::class;

    public ?Record $stub = null;

    // Skip the parent constructor's DbInterface requirement — findById is stubbed.
    public function __construct() {}

    public function findById(int|string $id): ?Record
    {
        return $this->stub;
    }
}

// ── Tests ──

it('returns the located record on a hit', function () {
    $table = new LoaderFakeTable();
    $table->stub = new LoaderFakeRecord(['id' => 'abc']);

    expect((new TableRecordLoader())->load($table, 'abc'))->toBe($table->stub);
});

it('throws RecordNotFound on a miss', function () {
    $table = new LoaderFakeTable();
    $table->stub = null;

    expect(fn() => (new TableRecordLoader())->load($table, 'nope'))
        ->toThrow(RecordNotFound::class);
});
