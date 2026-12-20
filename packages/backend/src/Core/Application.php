<?php

declare(strict_types=1);

namespace Handlr\Core;

use Handlr\Config\Config;
use Handlr\Core\Container\Container;

/**
 * A booted app: what the app's `handlrApp()` builds and returns.
 *
 * The entrypoint, the CLI scripts and the test kit each call `handlrApp()` once
 * and pass this around; nothing keeps it in static state. `handlrApp()` builds
 * a new one per call, so a test gets a fresh container.
 *
 * @example public/index.php
 *     $app = handlrApp();
 *     $kernel = new Kernel($app->container, new Router($app->container), $app->root);
 */
final readonly class Application
{
    public function __construct(
        public Container $container,
        public Config $config,
        public ServiceProviderRegistry $registry,
        public string $root,
    ) {}
}
