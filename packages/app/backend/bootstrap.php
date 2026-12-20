<?php

/**
 * Application Bootstrap
 *
 * Initializes the Handlr application by loading dependencies, environment variables,
 * and configuring the DI container. This file is shared by both web entrypoints
 * (public/index.php) and CLI scripts (migrations, seeders, etc.).
 *
 * @example Bootstrapping the app in a web entrypoint
 * ```php
 * require_once __DIR__ . '/../bootstrap.php';
 *
 * $app = handlrApp();
 * $kernel = new Kernel($app->container, new Router($app->container), $app->root);
 * ```
 *
 * @example Using the bootstrap in a CLI script
 * ```php
 * require_once __DIR__ . '/bootstrap.php';
 *
 * $db = handlrApp()->container->get(DbInterface::class);
 * ```
 *
 * @example Accessing the config after bootstrap
 * ```php
 * $isDebug = handlrApp()->config->get('app.debug');
 * ```
 */

require_once __DIR__ . '/vendor/autoload.php';

if (!defined('HANDLR_APP_ROOT')) {
    define('HANDLR_APP_ROOT', __DIR__);
}

const HANDLR_APP_APP_PATH = __DIR__ . '/app';

use Dotenv\Dotenv;
use Handlr\Config\ConfigLoader;
use Handlr\Core\Application;
use Handlr\Core\Container\Container;
use Handlr\Core\EventManager;
use Handlr\Core\ServiceProviderRegistry;
use Handlr\Database\ChangeRecorder;
use Handlr\Database\Db;
use Handlr\Database\DbInterface;
use Handlr\Database\NullRecorder;
use Handlr\Log\Logger;
use Psr\Log\LoggerInterface;

/**
 * App bootstrap used by both web entrypoints and CLI scripts.
 *
 * - Loads Composer autoload (above)
 * - Defines app path constants
 * - Loads .env into $_ENV
 * - Loads config into the DI container
 *
 * IMPORTANT: This must NOT create a Request or dispatch the router/kernel.
 *
 * Each call builds a new app; nothing is kept between calls. The entrypoint and
 * each CLI script call it once and pass the result along, and the test kit calls
 * it per test, so every test starts with a fresh container.
 */
function handlrApp(): Application
{
    // Load environment variables for both web + CLI usage.
    // Variables already in the environment win; no .env is fine (a container or
    // CI sets them directly).
    if (is_file(HANDLR_APP_ROOT . '/.env')) {
        Dotenv::createImmutable(HANDLR_APP_ROOT)->load();
    }

    // ── Framework-level singletons ──
    // Every Handlr app needs these regardless of which modules are enabled.
    // Anything app- or domain-specific (Auth bindings, event listeners, etc.)
    // belongs in a ServiceProvider, not here.
    $container = new Container();
    $container->singleton(EventManager::class);
    $container->singleton(LoggerInterface::class, new Logger(HANDLR_APP_ROOT . '/logs/app.log'));
    $container->bind(DbInterface::class, Db::class);

    // Change-capture seam default (handlr-backend 0.16+): a no-op recorder so any
    // Table can autowire in CLI (migrate/seed) as well as the web Kernel. A module
    // (undo/audit) rebinds it. Without this, autowiring a Table throws.
    $container->bind(ChangeRecorder::class, NullRecorder::class);

    // ── Config ──
    $configPath = HANDLR_APP_APP_PATH . '/config.php';
    $config = (new ConfigLoader())->load($configPath, $container);

    // Lock the database in as a singleton AFTER config is loaded so the lazy
    // PDO has its DSN/credentials available on first connect.
    $container->singleton(DbInterface::class, $container->get(DbInterface::class));

    // ── Service providers ──
    // Build the registry from `app.providers`, run the register() phase, fill
    // any config defaults the providers want, and wire their event listeners
    // into the EventManager. The Kernel handles the boot()/routes() phase
    // later (web only). CLI scripts skip those phases and only read the
    // declarative metadata (migration paths, seed paths).
    $registry = new ServiceProviderRegistry($container);
    $registry->addMany($config->get('app.providers', []));
    $registry->applyConfigDefaults($config);
    $registry->registerAll();
    $registry->applyEvents($container->get(EventManager::class));

    $container->singleton(ServiceProviderRegistry::class, $registry);

    return new Application($container, $config, $registry, HANDLR_APP_ROOT);
}
