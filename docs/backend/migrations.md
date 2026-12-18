# Migrations & Seeders

A **migration** is one change to your database's structure, kept in code and run in
order, so every copy of the app (yours, a teammate's, production) ends up with the same
tables. A **seeder** loads starting data: test users, sample records, the lists a new
app needs. You need both the moment there's a second database.

Both are plain PHP files in your app, and both run from the command line.

Run every command on this page from your app's `backend/` folder:

```bash
cd backend
```

## Migrations

A migration is one change to the schema. Make one with:

```bash
composer run make:migration CreateWidgetsTable
```

That writes `migrations/<timestamp>_create_widgets_table.php`. The timestamp in the file
name sets the order migrations run in.

```php
<?php

declare(strict_types=1);

use Handlr\Database\Migrations\BaseMigration;

class Migration_20261217093000_CreateWidgetsTable extends BaseMigration
{
    public function up(): void
    {
        $this->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `widgets` (
                `id` BINARY(16) NOT NULL PRIMARY KEY,
                `name` VARCHAR(120) NOT NULL,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
            )
            SQL);
    }
}
```

`up()` makes the change. There's no `down()` to undo it; see the next section for why.

### Migrations only go forward

A migration that has run somewhere that matters (a shared database, staging, production)
is history. To change that table, you write a **new** migration that changes it. You never
undo the old one.

Handlr has no `down()` and no rollback command, on purpose:

- **A rollback on real data destroys it.** The `down()` for "create the `widgets` table"
  is `DROP TABLE`, so rolling it back throws away every widget anyone saved since.
- **`down()` is code nobody runs until the day it matters,** and that's the day you find
  out it was wrong. If something is truly broken in production, the tool is a backup, not
  `down()`.
- **While you're developing, you don't need it either.** Until a migration has been
  shared, it's yours to change: edit it, then rebuild your local database from scratch.

**Not this:** undoing a migration to fix it, the way other frameworks' rollback commands
work. Handlr doesn't have one.

```bash
composer run migrate:rollback
# edit the migration...
composer run migrate
```

**This:** while it's only on your machine, edit it and rebuild.

```bash
# edit the migration...
composer run fresh
```

`fresh` drops every table, runs every migration, and reseeds (see [Seeders](#seeders)),
so you're back to a known starting point in one command. Once the migration is shared,
change the table with a new migration instead:

```bash
composer run make:migration AddColorToWidgets
```

### Helpers

`BaseMigration` gives you `exec($sql)` to run SQL, plus three checks for migrations that
should be safe to run against a database that may already have the change:

```php
public function up(): void
{
    if (!$this->columnExists('widgets', 'color')) {
        $this->exec('ALTER TABLE `widgets` ADD `color` VARCHAR(20) NULL');
    }

    if (!$this->indexExists('widgets', 'widgets_name_index')) {
        $this->exec('CREATE INDEX `widgets_name_index` ON `widgets` (`name`)');
    }
}
```

`tableExists($table)` works the same way.

### Running them

```bash
composer run migrate
```

That runs every migration that hasn't run yet, as one **batch**. The runner keeps track
in a `migrations` table: each migration that ran, and the batch it ran in.

```bash
composer run migrate:fresh
```

That drops every table and runs all the migrations again from the start.

> [!CAUTION] migrate:fresh drops every table in the database
> Not just the ones your migrations made: every table. Use it on a development database
> only.

### Migrations from service providers

A feature or module can ship its own migrations. Its service provider lists where they
are:

```php
public function migrationPaths(): array
{
    return [__DIR__ . '/../migrations'];
}
```

The runner reads every listed folder along with your app's `migrations/`, then sorts
all the files by timestamp. A module's migrations run in date order with yours, not all
at once before or after them.

## Seeders

A seed file returns an array: a Table class, then the rows to insert through it. Make
one with:

```bash
composer run make:seed widgets
```

```php
<?php

// seeds/widgets.php
use App\Widgets\WidgetsTable;

return [
    WidgetsTable::class => [
        ['name' => 'Sprocket'],
        ['name' => 'Gizmo'],
        ['name' => 'Doohickey'],
    ],
];
```

Each row becomes a Record and goes in through its Table's `insert()`, so a UUID `id` is
generated for any row that leaves it out.

### Related rows

Put child rows under `_relations`, and the seeder fills in the foreign key for you. It
names the key after the parent table: rows under a `users` row get `user_id`.

```php
return [
    UsersTable::class => [
        [
            'name' => 'Ada',
            '_relations' => [
                PostsTable::class => [
                    ['title' => 'First post'],
                    ['title' => 'Second post'],
                ],
            ],
        ],
    ],
];
```

### Running them

```bash
composer run seed
```

That runs every file in `seeds/`, plus any folders service providers list in
`seedPaths()`, in filename order. Number the files when one depends on another: the
skeleton's `001_users.php` runs before `002_roles_permissions.php`, because roles are
given to users. A file that depends on nothing, like `widgets.php`, needs no number.

To run one file, name it. The number is optional, so `users` finds `001_users.php`:

```bash
composer run seed -- users
```

```bash
composer run seed:fresh
```

That empties the seeded tables first, children before parents, then seeds them again.

```bash
composer run fresh
```

That's `migrate:fresh` followed by `seed:fresh`: a clean database with starter data. The
same warning applies: it drops every table.

### Seeds from service providers

A feature or module can ship starter data too. Its service provider lists the folders,
the same way it lists migrations:

```php
public function migrationPaths(): array
{
    return [__DIR__ . '/../migrations'];
}

public function seedPaths(): array
{
    return [__DIR__ . '/../seeds'];
}
```

`composer run seed` reads your app's `seeds/` and every listed folder, then runs all the
files together in filename order, so a module's `010_widget_types.php` slots in between
your own numbered seeds.

> [!WARNING] Seed file names must be unique across folders
> Give a module's seed files names your app won't use. If two folders both have a
> `010_widgets.php`, `composer run seed` stops before seeding anything and names both
> files, so you can rename one.

Two files can seed the same table, though: your `001_users.php` and a module's seed can
both list `UsersTable`, and every row from both gets inserted, in file order.

## See also

- [Database](./database): the Tables and Records that seeders insert through.
- [CLI & Makers](./cli): every `make:` command.
- [Service Providers](./service-providers): `migrationPaths()` and `seedPaths()`.
