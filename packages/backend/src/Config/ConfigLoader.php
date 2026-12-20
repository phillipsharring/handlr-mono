<?php

declare(strict_types=1);

namespace Handlr\Config;

use Adbar\Dot;
use Dotenv\Dotenv;
use Handlr\Core\Container\Container;

/**
 * Loads the app's .env and config file into a Config.
 *
 * Loads the .env file from the parent directory of the config file (it must
 * exist), then requires the PHP config file and fills a Config with what it
 * returns. Given a container, it builds the Config there and binds it, so the
 * rest of the app gets the same one.
 *
 * @example In the app's bootstrap:
 *     $config = (new ConfigLoader())->load(HANDLR_APP_APP_PATH . '/config.php', $container);
 *     // $container->get(Config::class) is now that Config
 *
 * @example Without a container:
 *     $config = (new ConfigLoader())->load('/app/app/config.php');
 *     $debug = $config->get('app.debug');
 */
final class ConfigLoader
{
    public function load(string $configPath, ?Container $container = null): Config
    {
        Dotenv::createImmutable(dirname($configPath) . '/../')->load();

        $configData = require $configPath; // NOSONAR

        $config = $container !== null
            ? $container->get(Config::class)
            : new Config(new Dot());

        $config->load($configData);

        // Bound as the instance itself, so every resolution returns this one.
        $container?->bind(Config::class, $config);

        return $config;
    }
}
