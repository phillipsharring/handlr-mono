<?php

declare(strict_types=1);

/**
 * Runs once, last, after `composer create-project` (post-create-project-cmd).
 *
 * The root composer.json is the skeleton's package definition: it names the
 * project `phillipsharring/handlr-app`, carries the skeleton's author and
 * homepage, and holds this one-time hook. Installing it also leaves a root
 * composer.lock and vendor/ that only contain Composer's own autoloader.
 * None of that belongs to the new app.
 *
 * This keeps the root composer.json for `composer check` and nothing else,
 * removes the root lock file and vendor/, then removes itself. The app's real
 * dependencies live in backend/composer.json and frontend/package.json.
 */

$root = dirname(__DIR__);
$composerPath = $root . '/composer.json';

$composer = json_decode((string) file_get_contents($composerPath), true, flags: JSON_THROW_ON_ERROR);

$slim = [
    'scripts' => [
        'check' => $composer['scripts']['check'] ?? 'php scripts/check.php',
    ],
    'scripts-descriptions' => [
        'check' => $composer['scripts-descriptions']['check']
            ?? 'Structural check of the app (migration names, duplicate routes, module refs).',
    ],
];

file_put_contents(
    $composerPath,
    json_encode($slim, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
);

$removeTree = function (string $path) use (&$removeTree): void {
    if (is_link($path) || is_file($path)) {
        unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            $removeTree($path . '/' . $entry);
        }
    }
    rmdir($path);
};

$removeTree($root . '/composer.lock');
$removeTree($root . '/vendor');
unlink(__FILE__);

echo "Cleaned up the skeleton's root composer.json, composer.lock and vendor/.\n";
