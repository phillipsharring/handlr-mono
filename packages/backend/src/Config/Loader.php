<?php

declare(strict_types=1);

namespace Handlr\Config;

use Handlr\Core\Container\Container;

/**
 * @deprecated 0.24 Use {@see ConfigLoader}: `(new ConfigLoader())->load($path, $container)`.
 *     Same behavior, as an instance. Removed in 0.25.
 */
class Loader
{
    /** @deprecated 0.24 Use {@see ConfigLoader::load()}. */
    public static function load(string $configPath, ?Container $container = null): Config
    {
        return (new ConfigLoader())->load($configPath, $container);
    }
}
