<?php

declare(strict_types=1);

use Handlr\Views\View;

/** A View that reads templates from a temp folder instead of the app's resources/views. */
final class ViewTestView extends View
{
    public static string $dir = '';

    public function __construct(string $templatePath, ?array $data = [])
    {
        $this->basePath = self::$dir;
        parent::__construct($templatePath, $data);
    }
}

beforeEach(function () {
    ViewTestView::$dir = sys_get_temp_dir() . '/handlr-views-' . bin2hex(random_bytes(4));
    mkdir(ViewTestView::$dir);
    file_put_contents(ViewTestView::$dir . '/item.php', '<li><?= $name ?></li>');
});

afterEach(function () {
    unlink(ViewTestView::$dir . '/item.php');
    rmdir(ViewTestView::$dir);
});

it('renders a template with its data', function () {
    expect((new ViewTestView('item', ['name' => 'Gizmo']))->render())->toBe('<li>Gizmo</li>');
});

it('renders the same template more than once in a request', function () {
    $first = (new ViewTestView('item', ['name' => 'Gizmo']))->render();
    $second = (new ViewTestView('item', ['name' => 'Sprocket']))->render();

    expect($first)->toBe('<li>Gizmo</li>');
    expect($second)->toBe('<li>Sprocket</li>');
});
