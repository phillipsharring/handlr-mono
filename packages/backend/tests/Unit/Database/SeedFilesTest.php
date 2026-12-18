<?php

declare(strict_types=1);

use Handlr\Database\Migrations\SeedFiles;

beforeEach(function () {
    $this->root = sys_get_temp_dir() . '/handlr-seeds-' . bin2hex(random_bytes(4));
    mkdir($this->root . '/app', 0777, true);
    mkdir($this->root . '/module', 0777, true);
});

afterEach(function () {
    foreach (glob($this->root . '/*/*.php') as $file) {
        unlink($file);
    }
    rmdir($this->root . '/app');
    rmdir($this->root . '/module');
    rmdir($this->root);
});

function writeSeed(string $path, string $returns): void
{
    file_put_contents($path, "<?php\n\nreturn {$returns};\n");
}

it('finds seed files across folders, in filename order', function () {
    writeSeed($this->root . '/app/001_users.php', '[]');
    writeSeed($this->root . '/app/widgets.php', '[]');
    writeSeed($this->root . '/module/010_widget_types.php', '[]');

    $names = array_map('basename', (new SeedFiles())->find([
        $this->root . '/app',
        $this->root . '/module',
    ]));

    expect($names)->toBe(['001_users.php', '010_widget_types.php', 'widgets.php']);
});

it('refuses two seed files with the same name, and names both', function () {
    writeSeed($this->root . '/app/010_widgets.php', '[]');
    writeSeed($this->root . '/module/010_widgets.php', '[]');

    (new SeedFiles())->find([$this->root . '/app', $this->root . '/module']);
})->throws(RuntimeException::class, 'Two seed files are named 010_widgets.php');

it('keeps the rows of every file that seeds the same table', function () {
    writeSeed($this->root . '/app/001_users.php', "['UsersTable' => [['name' => 'Ada']]]");
    writeSeed($this->root . '/module/002_more_users.php', "['UsersTable' => [['name' => 'Grace']]]");

    $data = (new SeedFiles())->load([
        $this->root . '/app/001_users.php',
        $this->root . '/module/002_more_users.php',
    ]);

    expect($data['UsersTable'])->toBe([['name' => 'Ada'], ['name' => 'Grace']]);
});

it('refuses a seed file that does not return an array', function () {
    writeSeed($this->root . '/app/broken.php', "'nope'");

    (new SeedFiles())->load([$this->root . '/app/broken.php']);
})->throws(RuntimeException::class, 'Seed file must return an array');
