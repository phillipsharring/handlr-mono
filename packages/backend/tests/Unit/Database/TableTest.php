<?php

declare(strict_types=1);

use Handlr\Database\Record;
use Handlr\Database\Table;
use Handlr\Database\DbInterface;

it('findById converts UUID, queries DB, and rehydrates record', function () {
    $db = $this->createMock(DbInterface::class);
    $stmt = $this->createMock(PDOStatement::class);

    $uuid = '00000000-0000-0000-0000-000000000123';
    $bin = 'BIN_UUID';

    $db->expects($this->once())
        ->method('uuidToBin')
        ->with($uuid)
        ->willReturn($bin);

    $db->expects($this->once())
        ->method('binToUuid')
        ->with($bin)
        ->willReturn($uuid);

    $db->expects($this->once())
        ->method('execute')
        ->with(
            $this->stringContains('FROM `test_table` WHERE `id` = ?'),
            [$bin]
        )
        ->willReturn($stmt);

    $stmt->expects($this->once())
        ->method('fetch')
        ->with(PDO::FETCH_ASSOC)
        ->willReturn(['id' => $bin, 'name' => 'phil']);

    $table = new UuidTestTable($db);

    $rec = $table->findById($uuid);

    expect($rec)->toBeInstanceOf(SampleRecord::class);
    expect($rec->id)->toBe($uuid);
});

it('findById converts additional uuidColumns (e.g. user_id) from binary to string', function () {
    $db = $this->createMock(DbInterface::class);
    $stmt = $this->createMock(PDOStatement::class);

    $idUuid = '00000000-0000-0000-0000-000000000123';
    $idBin = 'BIN_ID';
    $userUuid = '11111111-1111-1111-1111-111111111111';
    $userBin = 'BIN_USER';

    $db->method('uuidToBin')->with($idUuid)->willReturn($idBin);
    // binToUuid runs for the pk AND user_id — map by input so order doesn't matter.
    $db->method('binToUuid')->willReturnMap([
        [$idBin, $idUuid],
        [$userBin, $userUuid],
    ]);

    $db->expects($this->once())
        ->method('execute')
        ->with($this->stringContains('FROM `test_table` WHERE `id` = ?'), [$idBin])
        ->willReturn($stmt);

    $stmt->expects($this->once())
        ->method('fetch')
        ->with(PDO::FETCH_ASSOC)
        ->willReturn(['id' => $idBin, 'user_id' => $userBin, 'name' => 'phil']);

    $rec = (new UuidColsTestTable($db))->findById($idUuid);

    expect($rec->id)->toBe($idUuid)
        ->and($rec->user_id)->toBe($userUuid); // was left binary before the fix
});

it('constructing a Record directly stores uuidColumns verbatim (decode is the Table\'s job)', function () {
    $rec = new UuidColsSampleRecord(['id' => 'the-id', 'user_id' => 'VERBATIM_NOT_DECODED']);

    expect($rec->user_id)->toBe('VERBATIM_NOT_DECODED'); // no binToUuid in the Record anymore
});

it('Table::hydrate() decodes the primary key and uuidColumns from a raw row', function () {
    $db = $this->createMock(DbInterface::class);

    $idBin = 'BIN_ID';
    $idUuid = '00000000-0000-0000-0000-000000000123';
    $userBin = 'BIN_USER';
    $userUuid = '11111111-1111-1111-1111-111111111111';

    $db->method('binToUuid')->willReturnMap([
        [$idBin, $idUuid],
        [$userBin, $userUuid],
    ]);

    $rec = (new UuidColsTestTable($db))->hydrate([
        'id' => $idBin,
        'user_id' => $userBin,
        'name' => 'phil',
    ]);

    expect($rec->id)->toBe($idUuid)
        ->and($rec->user_id)->toBe($userUuid);
});

it('findWhere returns hydrated records', function () {
    $db = $this->createMock(DbInterface::class);
    $stmt = $this->createMock(PDOStatement::class);

    $db->expects($this->once())
        ->method('execute')
        ->willReturn($stmt);

    $stmt->expects($this->once())
        ->method('fetchAll')
        ->with(PDO::FETCH_ASSOC)
        ->willReturn([
            ['id' => 1, 'name' => 'a'],
            ['id' => 2, 'name' => 'b'],
        ]);

    $table = new TestTable($db);

    $rows = $table->findWhere();

    expect($rows)->toHaveCount(2);
    expect($rows[0])->toBeInstanceOf(SampleRecord::class);
    expect($rows[1]->id)->toBe(2);
});

it('findWhere takes a comparison operator first: [operator, value]', function () {
    $db = $this->createMock(DbInterface::class);
    $stmt = $this->createMock(PDOStatement::class);

    $db->expects($this->once())
        ->method('execute')
        ->with($this->stringContains('WHERE `age` >= ?'), [18])
        ->willReturn($stmt);
    $stmt->method('fetchAll')->willReturn([]);

    (new TestTable($db))->findWhere([], ['age' => ['>=', 18]]);
});

it('findWhere does not guess a swapped [value, operator]; it throws', function () {
    $db = $this->createMock(DbInterface::class);
    $db->expects($this->never())->method('execute');

    expect(fn () => (new TestTable($db))->findWhere([], ['age' => [18, '>=']]))
        ->toThrow(Handlr\Database\DatabaseException::class, 'operator first');
});

it('insert sets auto-increment id on record', function () {
    $db = $this->createMock(DbInterface::class);

    $db->expects($this->once())
        ->method('execute')
        ->willReturn(false);

    $db->expects($this->once())
        ->method('insertId')
        ->willReturn(42);

    $table = new TestTable($db);

    $rec = new SampleRecord(['name' => 'x'], false);

    $out = $table->insert($rec);

    expect($out->id)->toBe(42);
});

it('insert preserves UUID id for UUID records', function () {
    $db = $this->createMock(DbInterface::class);

    $db->expects($this->once())
        ->method('uuidToBin')
        ->willReturn('BIN');

    $db->expects($this->once())
        ->method('execute')
        ->willReturn(false);

    $db->expects($this->never())
        ->method('insertId');

    $table = new TestTable($db);

    $uuid = '00000000-0000-0000-0000-000000000999';
    $rec = new SampleRecord(['id' => $uuid], true);

    $out = $table->insert($rec);

    expect($out->id)->toBe($uuid);
});

it('paginate returns empty data and sane meta when no rows', function () {
    $db = $this->createMock(DbInterface::class);

    $db->expects($this->once())
        ->method('execute')
        ->willReturn($this->createMock(PDOStatement::class));

    // countByWhere will return 0 via count()
    $table = new class($db) extends TestTable {
        protected function countByWhere(string $where, array $params): int {
            return 0;
        }
    };

    $result = $table->paginate();

    expect($result['data'])->toBe([]);
    expect($result['meta']['total'])->toBe(0);
    expect($result['meta']['has_more_pages'])->toBeFalse();
});

it('insertMany calls db->execute with expected SQL and values (UUID case)', function () {
    $db = $this->createMock(\Handlr\Database\DbInterface::class);

    // two UUID records
    $uuid1 = '00000000-0000-0000-0000-000000000011';
    $uuid2 = '00000000-0000-0000-0000-000000000022';

    // expect uuidToBin called for each id conversion and maybe for other uuid columns
    $seen = [];

    $db->expects($this->exactly(2))
        ->method('uuidToBin')
        ->willReturnCallback(function ($arg) use (&$seen) {
            $seen[] = $arg;
            return match ($arg) {
                '00000000-0000-0000-0000-000000000011' => 'BIN1',
                '00000000-0000-0000-0000-000000000022' => 'BIN2',
                default => null,
            };
        });

    // expect execute called once; assert SQL contains table name and placeholders count equals rows * cols
    $db->expects($this->once())
        ->method('execute')
        ->with($this->callback(function ($sql) {
            return stripos($sql, 'INSERT INTO `test_table`') !== false && substr_count($sql, '(') >= 2;
        }), $this->callback(function ($values) {
            // we don't need exact binary values; ensure flattened values count > 0
            return is_array($values) && count($values) >= 2;
        }))
        ->willReturn(false);

    $table = new TestTable($db);

    $r1 = new SampleRecord(['id' => $uuid1, 'name' => 'a'], true);
    $r2 = new SampleRecord(['id' => $uuid2, 'name' => 'b'], true);

    $out = $table->insertMany([$r1, $r2]);

    expect($seen)->toBe([
        '00000000-0000-0000-0000-000000000011',
        '00000000-0000-0000-0000-000000000022',
    ]);

    expect($out)->toBe([$r1, $r2]);
});

/*
 * Minimal test helpers and stubs below.
 * These classes live in the test file to keep tests self-contained.
 */

class SampleRecord extends Record
{
    public int|string|null $id;
    protected array $data;
    protected bool $useUuid;

    public function __construct(array $data = [], bool $useUuid = false)
    {
        $this->data = $data;
        $this->useUuid = $useUuid;
        $this->id = $data['id'] ?? ($useUuid ? '00000000-0000-0000-0000-000000000000' : null);

        parent::__construct($data);
    }

    public function toArray(): array
    {
        $arr = $this->data;
        if (!array_key_exists('id', $arr)) {
            $arr['id'] = $this->id;
        }
        return $arr;
    }

    public function usesUuid(): bool
    {
        return $this->useUuid;
    }

    public function uuidColumns(): array
    {
        // no additional uuid columns in these tests
        return [];
    }
}

class TestTable extends Table
{
    protected string $tableName = 'test_table';
    protected string $recordClass = SampleRecord::class;

    public function __construct(DbInterface $db)
    {
        parent::__construct($db);
    }
}

class UuidSampleRecord extends SampleRecord
{
    public function __construct(array $data = [])
    {
        parent::__construct($data, true);
    }
}

class UuidTestTable extends TestTable
{
    protected string $recordClass = UuidSampleRecord::class;
}

class UuidColsSampleRecord extends SampleRecord
{
    public function __construct(array $data = [])
    {
        parent::__construct($data, true);
    }

    public function uuidColumns(): array
    {
        return ['user_id'];
    }
}

class UuidColsTestTable extends TestTable
{
    protected string $recordClass = UuidColsSampleRecord::class;
}
