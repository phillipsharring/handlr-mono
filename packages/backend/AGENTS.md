# Working in a Handlr app

Instructions for coding agents working in an app built on `phillipsharring/handlr-backend`.
Read [llms.txt](llms.txt) for the map of the framework; this file is how to do the common
jobs. Full docs: https://handlr.dev

## Where things are

- Run every command from the app's `backend/` folder. There is no `handlr` binary: the
  commands are composer scripts in `backend/composer.json`.
- Your code is in `backend/app/`, one folder per feature (`app/Widgets/...`).
- Migrations: `backend/migrations/`. Seeds: `backend/seeds/`. Tests: `backend/tests/`.
- Routes attach to junctions declared in `backend/app/routes.php`, from a feature's
  service provider. Providers are listed in `backend/app/config.php`.

## Rules that are easy to get wrong

- **Records: columns are `@property` docblock lines, never real public properties.** A real
  `public string $name;` hides the value stored in the Record's `$data`: reading it throws,
  and a value set on it is never saved by `update()`.
- **Records don't save themselves.** No `$record->save()`. Pass the record to its Table:
  `$table->insert($record)`, `$table->update($record)`.
- **Values a query adds** (`COUNT(...) AS item_count`) go in the Record's `$readOnly` list,
  so `update()` leaves them out.
- **Inputs extend `Handlr\Validation\ValidatedInput`.** Declare each field with a default,
  and in `validate()` copy values from `$this->sanitized('field')` only after
  `runValidation()` returns no errors. Never copy raw values from the request.
- **Validation rules are an array per field:** `'name' => ['required', 'string|trim,max:120']`.
  Inside one rule, `|` separates the name from its arguments; arguments are comma-separated,
  `key:value` or a bare flag. `'required|string'` as one string is a type error.
- **Server-set values come from the server.** The pipe passes `user_id` from
  `CurrentUser` as `$additionalData` to `makeValidatedInput()`, which overrides the request.
  Never trust a `user_id` from the request body.
- **Table conditions are operator-first:** `['priority' => ['>=', 3]]`, never `[3, '>=']`.
  Anything beyond simple lookups goes in a `Query` class with real SQL.
- **`Query::count()` and `exists()` take the query that fetches the rows,** not a
  `COUNT(*)` query; they wrap it. For a `COUNT` you wrote yourself, use `scalar()`.
- **Migrations only go forward.** Write `up()` only. To change a table that has shipped,
  write a new migration. There is no `down()` and no rollback.
- **No statics, facades or global helpers.** Inject dependencies through the constructor,
  the only place they come in: the container has no setter injection and calls no
  `init()`. (Views use the static `Escape` class; templates have no constructor.)
- **Keep base-class constructors small.** A class meant to be extended takes only what it
  needs itself, so a subclass that needs one more service repeats one argument, not five.

## Suggestions

- **Consider `VARCHAR` over `ENUM` columns.** Changing an `ENUM`'s values takes a migration;
  with a `VARCHAR(n)` column, the allowed values live in code (a backed PHP enum, or the
  `'in|a,b,c'` rule) and change with a code edit. Use `ENUM` if the app's author prefers it.

## Makers

Each one writes starting files under `backend/`.

| Command | Writes |
|---|---|
| `composer run make:record Widgets/WidgetRecord` | `app/Widgets/WidgetRecord.php` (`--no-uuid` for an integer id) |
| `composer run make:table Widgets/Widgets -- --record=WidgetRecord` | `app/Widgets/WidgetsTable.php` |
| `composer run make:migration CreateWidgetsTable` | `migrations/<timestamp>_create_widgets_table.php`, with the `widgets` table started |
| `composer run make:scaffold Widgets/ListWidgets` | an Input, Handler and Pipe in `app/Widgets/ListWidgets/`, and a Pest test in `tests/Unit/Widgets/ListWidgets/` (`--no-pipe`, `--event-only`) |
| `composer run make:handler Widgets/ArchiveWidget` | `app/Widgets/ArchiveWidgetHandler.php` |
| `composer run make:pipe Widgets/CreateWidget -- --post` | `app/Widgets/PostCreateWidget.php` (`--post`, `--patch` or `--delete`; GET by default) |
| `composer run make:seed widgets` | `seeds/widgets.php` |

Options go after `--`, so composer passes them through.

## Adding a feature

1. Make the record, table and migration. Add the columns to the migration's
   `CREATE TABLE` and as `@property` lines on the record.
2. `composer run migrate`.
3. Make the scaffold. Fill in the input's rules and fields and the handler's work. The
   generated pipe already builds the input, calls the handler and returns JSON.
4. Register the route in a service provider's `routes()` with
   `$router->intoJunction('api.authed')` (or another junction from `app/routes.php`), and
   add the provider to `app/config.php`.
5. Add the route to `EXPECTED_API_ROUTES` in `tests/Feature/RoutesTest.php`, with `use`
   lines for the pipe and the provider. The test fails on any route it doesn't expect.
6. `composer run test`.

## Migrations

```bash
# run every pending migration
composer run migrate

# drop every table and run every migration again (development only)
composer run migrate:fresh
```

While a migration exists only locally, edit it and rebuild with `composer run fresh`
(`migrate:fresh` then `seed:fresh`). Once it has been shared, never edit it: write a new
migration. `migrate:fresh` drops every table in the database, so never run it against
shared or production data.

## Seeders

```bash
# run every seed file, in filename order
composer run seed

# run one file; the number prefix is optional ("users" finds 001_users.php)
composer run seed -- users

# empty the seeded tables, then seed again
composer run seed:fresh
```

A seed file returns an array keyed by Table class. Each row becomes a Record and goes in
through the Table, so a UUID `id` is generated when the row leaves it out:

```php
<?php

declare(strict_types=1);

use App\Content\SeriesTable;
use App\Content\CollectionsTable;

return [
    SeriesTable::class => [
        [
            'name' => 'Epic Fantasy Series',
            'status' => 'active',
            '_relations' => [
                CollectionsTable::class => [
                    ['name' => 'Book One: The Beginning', 'position' => 1],
                    ['name' => 'Book Two: The Journey', 'position' => 2],
                ],
            ],
        ],
    ],
];
```

Rows under `_relations` get the parent's id as a foreign key, named after the parent
table, singular, plus `_id` (`series` gives `series_id`, `users` gives `user_id`).

Number seed files when one depends on another (`001_users.php` before
`002_roles_permissions.php`). Seed file names must be unique across the app's `seeds/` and
every provider's `seedPaths()`: `composer run seed` stops and names both files if two
share a name. Two files may seed the same table; all their rows are inserted.

### Filling a seeder with realistic data

When asked to seed a table:

1. `composer run make:seed <name>`.
2. Open the Table class for its `$tableName` and `$recordClass`.
3. Open the Record class. Its columns are the `@property` lines in its docblock (not
   PHP properties). Note `$uuidColumns` (foreign keys stored as UUIDs) and `$casts`.
   Skip anything in `$readOnly`: those aren't table columns.
4. Check the migration for `NOT NULL` columns and lengths.
5. Write 2 to 5 realistic rows. Use `_relations` for child tables, and leave `id` out
   unless another seed needs to refer to it.

## Tests

```bash
composer run test
```

Tests are Pest. A handler test builds the handler with stand-ins
(`$this->createMock(WidgetsTable::class)`) and calls `handle()` with an input.
