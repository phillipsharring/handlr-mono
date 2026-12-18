# Database

Every app stores data, and almost every one needs the same few things: run a query
safely, load a row by its id, save a change. Handlr gives you exactly those, with names
from the usual catalog of patterns: a **table gateway** (one object that does the SQL
for one table) and a **record** (one row of data). Anything more interesting, you write
in SQL yourself; there's no query builder (see
[What we deliberately leave out](/principles#what-we-deliberately-leave-out)).

Handlr's data layer has three parts: a thin PDO wrapper (`Db`), a **table gateway**
(`Table`) that does all the SQL for one table, and a **plain data object** (`Record`)
for one row. UUID primary keys are the default, and the BINARY(16)↔string conversion is
handled for you.

A Record never saves itself. There's no `$checklist->save()`: you hand the record to its
Table, `$checklists->update($checklist)`. That's the difference from Active Record, where
the row object knows how to load and save itself. Here the Table does the database work,
and the Record just holds the data.

## Db

`Db` (`src/Database/Db.php`) wraps PDO. It validates config **eagerly** (a MySQL DSN
must include `dbname=`) but connects **lazily** on the first query. Register it as a
**singleton**, so every Table and Query in the request uses the same connection.

```php
// returns PDOStatement|false
$db->execute('SELECT * FROM users WHERE id = ?', [$id]);
$db->insertId();
$db->beginTransaction(); $db->commit(); $db->rollBack();
// 16-byte BINARY ↔ string, idempotent
$db->uuidToBin($uuid);   $db->binToUuid($bin);
```

Transactions are yours to open; Handlr never wraps a request in one. The singleton is
what makes them work across tables: a transaction belongs to a connection, so because
every Table shares the one connection, a transaction you start covers writes through
all of them.

```php
$db->beginTransaction();
try {
    $checklists->update($checklist);
    $items->insertMany($newItems);
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    throw $e;
}
```

`DbInterface` also has a `NullDb` implementation for tests.

## Record

A `Record` is one row's data. It can't load or save itself; its Table does that. It's
also a good home for methods about that data, like formatting a name or a date for
display. Its columns live in an internal `$data` array reached through **magic
`__get`/`__set`** — you document them with `@property`
docblocks, not real properties.

```php
/**
 * @property string      $id
 * @property string      $user_id
 * @property string      $name
 * @property string|null $deleted_at
 */
final class ChecklistRecord extends Record
{
    // UUIDv7 id generated on construct
    protected bool $useUuid = true;

    // extra UUID cols to decode
    protected array $uuidColumns = ['user_id'];
    protected array $casts = ['created_at' => 'date'];
    // values a query adds, never saved (see "Values a query adds" below)
    protected array $readOnly = ['item_count'];
}
```

> [!WARNING] Never declare real public properties for columns
> A real `public ?string $name = null;` **shadows** the `__get`/`__set` magic, so the
> value never reaches `$data` — and `update()` / `toPersistableArray()` silently drop
> it. Use `@property` docblocks only — this is the single most common Record mistake.

**Not this:** a real property hides the column. Reading it throws "must not be accessed
before initialization", and a value you set on it never reaches `update()`.

```php
final class ChecklistRecord extends Record
{
    public string $name;
}
```

**This:** an `@property` line. The value lives in the Record's `$data`, where `toArray()`,
`insert()` and `update()` find it.

```php
/**
 * @property string $name
 */
final class ChecklistRecord extends Record
{
}
```

> [!NOTE] The one place Handlr uses magic
> Handlr avoids magic: no facades, no hidden globals, nothing resolved by naming
> convention. Record's `__get`/`__set` are a deliberate exception. A row's columns come
> from the database, not from PHP, and the Table has to read them all back out as one
> array to save them. Keeping them in `$data` gives the Table that array, lets `$casts`
> run on every read, and still lets you write `$checklist->name`. The `@property` lines
> give your editor and static analysis the types back.
>
> The cost is that a misspelled column fails quietly on read: `$checklist->nmae` returns
> `null` instead of throwing. (A misspelled *write* does fail loud, but only later, when
> `update()` sends a column the table doesn't have.) The `@property` lines are your
> guard: with them, your editor autocompletes the real column names, so a misspelling
> stands out as the one name it didn't offer.

**Not this:** a misspelled column. Nothing complains; you just get `null`.

```php
if ($checklist->nmae === '') {
    // never true: nmae isn't a column, so it reads as null
}
```

**This:** declare every column with `@property`, and read only the names your editor
offers.

```php
/**
 * @property string $name
 */
final class ChecklistRecord extends Record {}

if ($checklist->name === '') {
    // ...
}
```

Useful methods, on the `ChecklistRecord` above loaded with one row:

```php
$checklist->toArray();
// the primary key plus every column, for API output:
// [
//     'id'         => '0193a1b2-…',
//     'user_id'    => '0193a1b2-…',
//     'name'       => 'Groceries',
//     'created_at' => '2026-12-01 09:30:00',
//     'item_count' => '3',
// ]

$checklist->toPersistableArray();
// the same, minus the $readOnly columns (no 'item_count'):
// what insert() and update() write

json_encode($checklist);
// toArray() as JSON: {"id":"0193a1b2-…","user_id":"0193a1b2-…",…}

$checklist->usesUuid();
// true

$checklist->primaryKey();
// 'id'

$checklist->uuidColumns();
// ['user_id']

$checklist->readOnlyColumns();
// ['item_count']

$checklist->created_at;
// a DateTime: $casts applies on read ('date', 'int', 'float', 'bool', 'string')
```

`toArray()` gives you the values as stored. `$casts` only applies when you read one
column, like `$checklist->created_at`.

### Values a query adds (`$readOnly`)

Sometimes a query returns more than the table holds. Loading checklists with how many
items each one has is a `COUNT` over the `items` table: `item_count` isn't a column on
`checklists`, but you want to read it off the record like one.

List those names in `$readOnly`. The Record reads them like any other column, and the
Table leaves them out when it saves, so `update()` never tries to write an `item_count`
column that doesn't exist. Nothing is calculated in PHP: the value is whatever your SQL
selected.

```php
/**
 * @property string $name
 * @property int    $item_count
 */
final class ChecklistRecord extends Record
{
    protected bool $useUuid = true;
    protected array $uuidColumns = ['user_id'];
    protected array $casts = ['item_count' => 'int'];
    protected array $readOnly = ['item_count'];
}

final class ChecklistsQuery extends Query
{
    public function withItemCount(string $id): ?array
    {
        $sql = <<<'SQL'
            SELECT    `c`.*, COUNT(`i`.`id`) AS `item_count`
            FROM      `checklists` AS `c`
            LEFT JOIN `items` AS `i` ON `i`.`checklist_id` = `c`.`id`
            WHERE     `c`.`id` = ?
            GROUP BY  `c`.`id`
            SQL;

        return $this->row($sql, [$this->uuidToBin($id)]);
    }
}
```

Then, in a handler:

```php
$row = $this->checklistsQuery->withItemCount($id);
$checklist = $this->checklists->hydrate($row);

$checklist->item_count;
// 3

$checklist->name = 'Weekly groceries';
$this->checklists->update($checklist);
// saves the new name; item_count is left out
```

The value is only there when the query selected it. A checklist loaded with
`findById()` runs a plain `SELECT` on `checklists`, so its `item_count` reads as `null`.

> [!WARNING] Before 0.21 this was `$computed`
> Rename `$computed` to `$readOnly` in your Records. The old name is ignored now, so
> `update()` would try to write those columns and fail on a column the table doesn't
> have. (Nothing was ever computed in PHP; the values come from your query.)

For a value you work out in PHP, like a full name from first and last, write a method on
the Record. To include it in API output, override `toArray()`. Saving doesn't use
`toArray()`, so the extra key never reaches the database:

```php
final class UserRecord extends Record
{
    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function toArray(): array
    {
        return [...parent::toArray(), 'full_name' => $this->fullName()];
    }
}
```

## Table

`Table` (`src/Database/Table.php`) is the gateway. Extend it with a table name and
record class:

```php
/** @extends Table<ChecklistRecord> */
final class ChecklistsTable extends Table
{
    // note: $tableName, not $table
    protected string $tableName   = 'checklists';
    protected string $recordClass = ChecklistRecord::class;
}
```

The `@template T of Record` annotation means `findById()` and a `Table<T>`-typed
record loader carry the concrete record type through to your IDE and static analysis.

### Reads

```php
// ?Record — use for pk lookups
$table->findById($id);

// ?Record
$table->findFirst($columns, $conditions, $orderBy);

// Record[]
$table->findWhere($columns, $conditions, $orderBy, $limit, $offset);

// {data, meta}
$table->paginate($columns, $conditions, $page, $perPage, $orderBy);

// int
$table->count($conditions);

// Record — from a custom-query row
$table->hydrate($rawRow);
```

> [!TIP] Use `findById()` for primary-key lookups
> `findFirst` with multiple UUID conditions can behave surprisingly around binary
> conversion. For a pk lookup use `findById($id)`; when you need ownership too,
> `findById` then check the owner in code (or let a [Policy](./authorization) do it).

For `GET /checklists/{id:uuid}`, the input says what it accepts:

```php
final class GetChecklistInput extends ValidatedInput
{
    public string $id = '';
    public string $user_id = '';

    public function validate(): array
    {
        $errors = $this->runValidation([
            'id'      => ['required', 'uuid'],
            'user_id' => ['required', 'uuid'],
        ]);

        if ($errors === []) {
            $this->id = $this->sanitized('id');
            $this->user_id = $this->sanitized('user_id');
        }

        return $errors;
    }
}
```

The pipe takes `id` from the route and `user_id` from the session, never from the
request body:

```php
[$input, $errors] = $this->factory->makeValidatedInput(
    $request,
    GetChecklistInput::class,
    'validate',
    ['user_id' => $this->currentUser->getUserId()],
);
```

And the handler loads by primary key, then checks the owner:

```php
$checklist = $this->checklists->findById($input->id);

if ($checklist === null || $checklist->user_id !== $input->user_id) {
    throw new RecordNotFound('No such checklist.');
}
```

`user_id` goes in as `$additionalData`, which wins over the body and the route, so a
request that sends its own `"user_id"` can't pose as someone else. And someone else's
checklist gets the same 404 as one that doesn't exist, so the answer doesn't reveal
which ids are real.

`hydrate($row)` is the sanctioned way to turn a **raw custom-query row** into a
record — it decodes the pk and every `$uuidColumns` entry from BINARY(16). Do **not**
use `new ChecklistRecord($row)` for a DB row: the constructor stores data verbatim
and won't decode the binary UUIDs, so `$record->user_id` would be raw bytes.

```php
// a raw row from your own SQL: id and user_id are still BINARY(16)
$row = $this->checklistsQuery->withItemCount($id);

$checklist = $this->checklists->hydrate($row);

$checklist->user_id;
// '0193a1b2-…', a string again
```

### Writes

```php
// returns the record (auto-inc id back-filled for non-uuid rows)
$table->insert($record);

// single multi-row INSERT (ids not back-filled)
$table->insertMany($records);

// affected rows; excludes pk + updated_at; throws with no id
$table->update($record);

// hard delete; affected rows
$table->delete($record);
```

For soft delete, keep a `deleted_at` column and set it via `update()` rather than
`delete()`.

### Conditions DSL

`$conditions` is an assoc array: the column name, then what it must match. Everything
it supports:

| You write | SQL | Notes |
|---|---|---|
| `['status' => 'active']` | `status = ?` | a plain value means equals |
| `['deleted_at' => null]` | `deleted_at IS NULL` | |
| `['archived_at' => ['NOT NULL']]` | `archived_at IS NOT NULL` | |
| `['priority' => ['=', 3]]` | `priority = ?` | same as the plain value |
| `['status' => ['!=', 'deleted']]` | `status != ?` | `<>` works too |
| `['priority' => ['>', 3]]` | `priority > ?` | also `<`, `>=`, `<=` |
| `['name' => ['LIKE', '%grocery%']]` | `name LIKE ?` | you write the `%` |
| `['name' => ['NOT LIKE', 'test%']]` | `name NOT LIKE ?` | |
| `['created_at' => ['BETWEEN', '2026-01-01', '2026-12-31']]` | `created_at BETWEEN ? AND ?` | both ends included |
| `['status' => ['IN', ['active', 'pinned']]]` | `status IN (?, ?)` | an empty list matches nothing |
| `['role' => ['NOT IN', ['banned']]]` | `role NOT IN (?)` | an empty list matches everything |

The operator always comes first: `['>=', 10]`, never `[10, '>=']`, which throws. Operators
aren't case-sensitive (`'like'` works). Anything not in the table throws, naming the
operators you can use.

Every operator also has a named form, for when you'd rather spell it out:

```php
['priority' => ['operator' => '>=', 'value' => 3]]
[
    'created_at' => [
        'operator' => 'BETWEEN',
        'value'    => ['2026-01-01', '2026-12-31'],
    ],
]
```

Values always go in as bound parameters, never pasted into the SQL. UUID columns (the
primary key and anything in `$uuidColumns`) are converted to BINARY(16) for you, in every
form above.

Every condition must hold (they're joined with `AND`), and an empty `$columns` array
means every column:

```php
// this user's checklists that aren't deleted, newest first
$checklists->findWhere(
    [],
    ['user_id' => $userId, 'deleted_at' => null],
    [['created_at', 'DESC']],
);

// active or pinned lists with "grocery" in the name, made this year
$checklists->findWhere([], [
    'status'     => ['IN', ['active', 'pinned']],
    'name'       => ['LIKE', '%grocery%'],
    'created_at' => ['BETWEEN', '2026-01-01', '2026-12-31'],
]);

// just the ids and names of archived lists
$checklists->findWhere(['id', 'name'], [
    'archived_at' => ['NOT NULL'],
]);
```

`orderBy` is **indexed**, not assoc: `[['created_at', 'DESC'], ['name', 'ASC']]`.
Identifiers are validated (`^[a-zA-Z_][a-zA-Z0-9_]*$`) and backtick-quoted; `table.col`
is supported. UUID pk/columns are auto-converted for conditions.

## Query

For read models that don't fit CRUD, extend `Query` (`src/Database/Query.php`) and
write SQL directly (HEREDOC/NOWDOC, backtick identifiers, one clause per line):

```php
final class ChecklistsQuery extends Query
{
    public function isOwnedBy(
        string $checklistId,
        string $userId,
    ): bool {
        $sql = <<<'SQL'
            SELECT 1
            FROM   `checklists`
            WHERE  `id` = ?
            AND    `user_id` = ?
            SQL;
        return $this->exists($sql, [
            $this->uuidToBin($checklistId),
            $this->uuidToBin($userId),
        ]);
    }
}
```

The protected helpers, all on one query:

```php
$sql = 'SELECT `name` FROM `checklists` WHERE `user_id` = ? ORDER BY `name`';
$params = [$this->uuidToBin($userId)];

$this->rows($sql, $params);
// every row: [['name' => 'Groceries'], ['name' => 'Packing']]

$this->row($sql, $params);
// the first row: ['name' => 'Groceries'], or null when there are none

$this->column($sql, $params);
// one column, every row, as a flat list: ['Groceries', 'Packing']

$this->scalar($sql, $params);
// one value, the first column of the first row: 'Groceries'
// (false when there are no rows)

$this->count($sql, $params);
// how many rows the query returns: 2

$this->exists($sql, $params);
// whether it returns any: true
```

And the UUID pair, for BINARY(16) columns:

```php
$this->uuidToBin('0193a1b2-…');
// 16 raw bytes, to pass as a parameter

$this->binToUuid($row['id']);
// '0193a1b2-…': rows() and row() hand back BINARY(16) columns as raw bytes
```

### One base query, three answers

`count()` and `exists()` take the query you'd use to fetch the rows, not a
`COUNT(*)` query, and wrap it (`SELECT COUNT(*) FROM (…)`, `SELECT EXISTS(…)`). So one
query can answer "which", "how many" and "any at all", and the three can't disagree:

```php
final class UserPostsQuery extends Query
{
    private const POSTS = <<<'SQL'
        SELECT `id`, `name`, `description`
        FROM   `posts`
        WHERE  `user_id` = ?
        SQL;

    public function all(string $userId): array
    {
        return $this->rows(self::POSTS, [$this->uuidToBin($userId)]);
    }

    public function total(string $userId): int
    {
        return $this->count(self::POSTS, [$this->uuidToBin($userId)]);
    }

    public function any(string $userId): bool
    {
        return $this->exists(self::POSTS, [$this->uuidToBin($userId)]);
    }
}
```

Leave `LIMIT`/`OFFSET` off the base query: `count()` counts what the query returns, so a
`LIMIT 10` would cap the count at 10. Add them where you fetch a page.

> [!WARNING] `count()` used to take a `COUNT(*)` query
> Before 0.20, `count()` ran a `SELECT COUNT(*)` query you wrote. Now it counts the rows
> of the query you pass, so a `COUNT(*)` query would count its own single row and return
> 1. `count()` throws when handed a query that starts with `SELECT COUNT(`; for any
> `COUNT` query of your own (including one at the end of a `WITH` query), use
> `(int) $this->scalar($sql, $params)`.

## Migrations & seeders

Creating tables and loading starter data have their own page:
[Migrations & Seeders](./migrations).

## See also

- [Authorization](./authorization) — `Table` + `Record` are what a route loads.
- [Migrations & Seeders](./migrations): creating the tables these classes read and write.
- [CLI & Makers](./cli) — `make:record`, `make:table`, `make:migration`, `migrate`, `seed`.
