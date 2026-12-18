<?php

declare(strict_types=1);

namespace Handlr\Database\Migrations;

use RuntimeException;

/**
 * Finds the seed files to run and loads what they return.
 *
 * Seed files can live in the app's seeds/ folder and in any folder a service
 * provider lists in seedPaths(). They run together, in filename order.
 */
class SeedFiles
{
    /**
     * Every seed file in the given folders, sorted by file name.
     *
     * File names must be unique across all the folders: two files named
     * 010_widgets.php would be ambiguous (which one does `seed -- widgets`
     * mean?), so this throws and names both instead of quietly picking one.
     *
     * @param string[] $dirs
     * @return string[] Full paths, in the order to run them.
     */
    public function find(array $dirs): array
    {
        $files = [];

        foreach ($dirs as $dir) {
            foreach (glob($dir . '/*.php') ?: [] as $path) {
                $name = basename($path);

                if (isset($files[$name])) {
                    throw new RuntimeException(
                        "Two seed files are named {$name}:\n"
                        . "  {$files[$name]}\n"
                        . "  {$path}\n"
                        . 'Seed file names must be unique across seeds/ and every '
                        . "provider's seedPaths(). Rename one of them."
                    );
                }

                $files[$name] = $path;
            }
        }

        ksort($files);

        return array_values($files);
    }

    /**
     * Load the seed files and combine what they return.
     *
     * Each file returns [TableClass => rows]. When two files seed the same
     * table, both sets of rows are kept, in file order.
     *
     * @param string[] $paths
     * @return array<class-string, array<int, array<string, mixed>>>
     */
    public function load(array $paths): array
    {
        $combined = [];

        foreach ($paths as $path) {
            $data = require $path;

            if (!is_array($data)) {
                throw new RuntimeException("Seed file must return an array: {$path}");
            }

            foreach ($data as $tableClass => $rows) {
                $combined[$tableClass] = [...($combined[$tableClass] ?? []), ...$rows];
            }
        }

        return $combined;
    }
}
