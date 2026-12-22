<?php

declare(strict_types=1);

use Adbar\Dot;
use Handlr\Config\Config;
use Handlr\Core\Container\Container;
use Handlr\Database\ChangeRecorder;
use Handlr\Database\Db;
use Handlr\Database\DbInterface;
use Handlr\Database\Migrations\Seeder;
use Handlr\Database\NullRecorder;
use Handlr\Database\Record;
use Handlr\Database\Table;

final class SeederTestTagRecord extends Record
{
    protected bool $useUuid = false;
}

/** A table that needs a service besides the database, like a module's UsersTable. */
final class SeederTestTagsTable extends Table
{
    protected string $tableName = 'tags';
    protected string $recordClass = SeederTestTagRecord::class;

    public function __construct(DbInterface $db, ChangeRecorder $recorder, public readonly Config $config)
    {
        parent::__construct($db, $recorder);
    }
}

it('builds table classes through the container, so a table can ask for services', function () {
    $container = new Container();
    $config = new Config(new Dot(['database' => ['dsn' => 'sqlite::memory:', 'user' => '', 'password' => '']]));
    $container->singleton(Config::class, $config);
    $container->singleton(DbInterface::class, new Db($config));
    $container->bind(ChangeRecorder::class, NullRecorder::class);
    $db = $container->get(DbInterface::class);
    $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT)');

    $counts = (new Seeder($db, $container))->seed([
        SeederTestTagsTable::class => [['id' => 1, 'name' => 'php'], ['id' => 2, 'name' => 'htmx']],
    ]);

    expect($counts)->toBe([SeederTestTagsTable::class => 2]);
    expect($db->execute('SELECT name FROM tags ORDER BY id')->fetchAll(PDO::FETCH_COLUMN))->toBe(['php', 'htmx']);
});
