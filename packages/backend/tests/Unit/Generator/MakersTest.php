<?php

declare(strict_types=1);

use Handlr\Generator\GeneratedFile;
use Handlr\Generator\MakerInterface;
use Handlr\Generator\Makers\MigrationMaker;
use Handlr\Generator\Makers\RecordMaker;
use Handlr\Generator\Makers\ScaffoldMaker;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;

/**
 * Run a maker the way the console does, from inside $cwd (makers write relative
 * to the current directory), and return what it generated.
 *
 * @return GeneratedFile[]
 */
function runMaker(MakerInterface $maker, array $args, string $cwd): array
{
    $definition = new InputDefinition();
    foreach ($maker->arguments() as [$name, $mode, $description]) {
        $definition->addArgument(new InputArgument($name, $mode, $description));
    }
    foreach ($maker->options() as [$name, $shortcut, $mode, $description]) {
        $definition->addOption(new InputOption($name, $shortcut, $mode, $description));
    }

    $previous = getcwd();
    chdir($cwd);
    try {
        return $maker->generate(new ArrayInput($args, $definition), dirname(__DIR__, 3) . '/stubs');
    } finally {
        chdir($previous);
    }
}

/** A generated file must at least be valid PHP. */
function expectValidPhp(GeneratedFile $file): void
{
    $base = tempnam(sys_get_temp_dir(), 'maker');
    $tmp = $base . '.php';
    file_put_contents($tmp, $file->content);
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmp) . ' 2>&1', $output, $code);
    unlink($tmp);
    unlink($base);
    expect($code)->toBe(0, basename($file->path) . ': ' . implode("\n", $output));
}

beforeEach(function () {
    $this->cwd = sys_get_temp_dir() . '/handlr-makers-' . bin2hex(random_bytes(4));
    mkdir($this->cwd);
    $this->cwd = realpath($this->cwd);   // macOS: /var is really /private/var, and getcwd() says so
});

afterEach(function () {
    rmdir($this->cwd);
});

// ── make:migration ──

it('names the table in a create-table migration', function (string $name) {
    [$file] = runMaker(new MigrationMaker(), ['name' => $name], $this->cwd);

    expect($file->content)
        ->toContain('CREATE TABLE IF NOT EXISTS `widgets`')
        ->not->toContain('function down(');
    expect(basename($file->path))->toEndWith('_create_widgets_table.php');
    expectValidPhp($file);
})->with(['create_widgets_table', 'CreateWidgetsTable']);

it('leaves a placeholder table name for other migrations', function () {
    [$file] = runMaker(new MigrationMaker(), ['name' => 'add_index_to_posts'], $this->cwd);

    expect($file->content)->toContain('`your_table`');
    expectValidPhp($file);
});

// ── make:scaffold ──

it('scaffolds an input, handler, pipe and test that are valid PHP', function () {
    $files = runMaker(new ScaffoldMaker(), ['name' => 'Widgets/ListWidgets'], $this->cwd);

    $paths = array_map(fn (GeneratedFile $f) => substr($f->path, strlen($this->cwd) + 1), $files);
    expect($paths)->toBe([
        'app/Widgets/ListWidgets/ListWidgetsInput.php',
        'app/Widgets/ListWidgets/ListWidgetsHandler.php',
        'app/Widgets/ListWidgets/ListWidgetsPipe.php',
        'tests/Unit/Widgets/ListWidgets/ListWidgetsTest.php',
    ]);

    foreach ($files as $file) {
        expectValidPhp($file);
        expect($file->content)->not->toContain('{{');
    }
});

it('wires the scaffolded pipe to its own input and handler', function () {
    $files = runMaker(new ScaffoldMaker(), ['name' => 'Widgets/ListWidgets'], $this->cwd);
    $pipe = $files[2]->content;

    expect($pipe)
        ->toContain('namespace App\Widgets\ListWidgets;')
        ->toContain('use Handlr\Core\Request;')
        ->toContain('use Handlr\Core\Response;')
        ->toContain('private ListWidgetsHandler $handler')
        ->toContain('ListWidgetsInput::class');
});

it('skips the pipe and test for --event-only', function () {
    $files = runMaker(new ScaffoldMaker(), ['name' => 'Widgets/WidgetCreated', '--event-only' => true], $this->cwd);

    expect($files)->toHaveCount(2);
});

// ── make:record ──

it('documents columns with @property, never real public properties', function () {
    [$file] = runMaker(new RecordMaker(), ['name' => 'Widgets/WidgetRecord'], $this->cwd);

    expect($file->content)
        ->toContain('@property string $name')
        ->toContain('protected array $readOnly')
        ->not->toContain('$computed')
        ->not->toMatch('/^\s*(\/\/\s*)?public\s+\??\w+\s+\$/m');
    expectValidPhp($file);
});

it('scaffolds an input that extends ValidatedInput and runs', function () {
    $files = runMaker(new ScaffoldMaker(), ['name' => 'Gadgets/ListGadgets'], $this->cwd);
    $input = $files[0];

    expect($input->content)->toContain('extends ValidatedInput');

    $tmp = tempnam(sys_get_temp_dir(), 'input') . '.php';
    file_put_contents($tmp, $input->content);
    require $tmp;
    unlink($tmp);

    $validator = new Handlr\Validation\Validator(
        new Handlr\Validation\Rules\RuleValidatorFactory(),
        new Handlr\Validation\Sanitizers\SanitizerFactory(),
    );
    $generated = new App\Gadgets\ListGadgets\ListGadgetsInput([], $validator);

    expect($generated->validate())->toBe([]);
});
