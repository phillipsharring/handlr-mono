<?php

declare(strict_types=1);

namespace Handlr\Core;

use Handlr\Core\Container\Container;
use Handlr\Core\Routes\Router;
use Handlr\Database\ChangeRecorder;
use Handlr\Database\Db;
use Handlr\Database\NullRecorder;
use Handlr\Log\Logger;
use Handlr\Mail\Mailer;
use Handlr\Pipes\ErrorPipe;
use Handlr\Pipes\LogPipe;
use Handlr\RecordLoading\RecordRegistry;
use Handlr\RecordLoading\RecordLoader;
use Handlr\RecordLoading\TableRecordLoader;
use Handlr\Session\CookieTransport;
use Handlr\Session\DatabaseSessionDriver;
use Handlr\Session\Session;
use Handlr\Session\SessionInterface;
use Handlr\Session\SessionTransport;
use SessionHandlerInterface;

/**
 * Application kernel that bootstraps and wires together core services.
 *
 * Singleton that initializes the application by loading the bootstrap file,
 * registering core services (logger, database, session), adding global pipes,
 * and loading route definitions.
 *
 * @example
 *     $kernel = Kernel::getInstance($container, $router, '/var/www/app');
 *     $router = $kernel->getRouter();
 *     $container = Kernel::getContainer();
 */
final class Kernel
{
    /** @var Kernel|null Singleton instance */
    private static ?Kernel $instance = null;

    /** @var string Absolute path to the application root directory */
    private string $appRoot;

    /** @var Container Dependency injection container */
    private Container $container;

    /** @var Router HTTP router instance */
    private Router $router;

    /** Private constructor to enforce singleton pattern. */
    private function __construct() {}

    /**
     * Initialize the kernel with dependencies and boot the application.
     *
     * Loads bootstrap file, registers core services, adds global pipes,
     * and loads route definitions. Called automatically by getInstance().
     *
     * @param Container $container The DI container instance
     * @param Router $router The router instance
     * @param string $appRoot Absolute path to the application root
     */
    public function initialize(Container $container, Router $router, string $appRoot): void
    {
        $this->container = $container;
        $this->router = $router;
        $this->appRoot = $appRoot;

        $this->loadBootstrap();
        $this->registerServices();
        $this->registerGlobalPipes();

        // Bind the Router as a singleton so providers (and anything else) can
        // resolve it from the container if they need to.
        $this->container->singleton(Router::class, $this->router);

        // Order matters here:
        //   1. boot() lets providers do general runtime wiring.
        //   2. App routes load next so they can declare junctions that
        //      providers will fill in step 3.
        //   3. Provider routes() run last and may attach to any junction the
        //      app declared in step 2.
        $this->bootProviders();
        $this->loadRoutes();
        $this->applyProviderRoutes();
    }

    /**
     * Get or create the singleton kernel instance.
     *
     * On first call, creates and initializes the kernel. Subsequent calls
     * return the existing instance (parameters are ignored after first call).
     *
     * @param Container $container The DI container instance
     * @param Router $router The router instance
     * @param string $appRoot Absolute path to the application root
     * @return Kernel The singleton kernel instance
     */
    public static function getInstance(Container $container, Router $router, string $appRoot): Kernel
    {
        if (self::$instance === null) {
            self::$instance = new self();
            self::$instance->initialize($container, $router, $appRoot);
        }

        return self::$instance;
    }

    /**
     * Get the DI container from the kernel singleton.
     *
     * @return Container The container instance
     * @throws \RuntimeException If the kernel has not been initialized
     */
    public static function getContainer(): Container
    {
        if (self::$instance === null) {
            throw new \RuntimeException('Kernel has not been initialized yet.');
        }

        return self::$instance->container;
    }

    /**
     * Get the router instance.
     *
     * @return Router The router instance
     */
    public function getRouter(): Router
    {
        return $this->router;
    }

    /**
     * Register all core services with the container.
     */
    private function registerServices(): void
    {
        // Per-request identity, reset each dispatch. Registered before the logger
        // and global pipes so LogPipe can inject the same instance.
        $this->container->singleton(RequestTrace::class, new RequestTrace());

        $this->registerReplaceableDefaults();

        $this->registerLogger();
        $this->registerDatabase();
        $this->registerSession();
        $this->registerMailer();
        $this->registerRecordLoading();
    }

    /**
     * Register the resolution registry (populated by providers) and the default
     * RecordLoader used by the route LoadRecordPipe.
     */
    private function registerRecordLoading(): void
    {
        $this->container->singleton(RecordRegistry::class, new RecordRegistry());
        $this->container->bind(RecordLoader::class, TableRecordLoader::class);
    }

    /**
     * Register the Logger singleton.
     *
     * Uses LOG_FILE env var if set, otherwise defaults to {appRoot}/logs/app.log.
     */
    private function registerLogger(): void
    {
        $logFile = ($_ENV['LOG_FILE'] ?? null) ?: $this->appRoot . '/logs/app.log';
        $this->container->singleton(Logger::class, new Logger($logFile));
    }

    /**
     * Register the database binding for lazy resolution.
     */
    private function registerDatabase(): void
    {
        // Resolve lazily; the container can construct it when first requested.
        $this->container->bind(Db::class, Db::class);
    }

    /**
     * Register the session singleton.
     *
     * Session data is stored by a SessionHandlerInterface. The default is
     * DatabaseSessionDriver (the `sessions` table). To store sessions somewhere
     * else (files, Redis, ...), register your own SessionHandlerInterface in the
     * app's bootstrap or a provider's register(); the Kernel uses it instead.
     * An app that registers a whole SessionInterface keeps that too.
     */
    private function registerSession(): void
    {
        if ($this->container->has(SessionInterface::class)) {
            return;
        }

        $handler = $this->container->has(SessionHandlerInterface::class)
            ? $this->container->get(SessionHandlerInterface::class)
            : new DatabaseSessionDriver($this->container->singleton(Db::class));

        $this->container->singleton(
            SessionInterface::class,
            new Session($handler, $this->container->get(Cookies::class)),
        );
    }

    /**
     * Defaults that an app or a module is meant to replace.
     *
     * The app's bootstrap and every provider's register() run BEFORE the Kernel
     * initializes, so a plain bind() here would silently overwrite whatever they
     * chose. Each default is bound only when nothing is registered yet.
     *
     * - ChangeRecorder: the change-capture seam. NullRecorder records nothing, so a
     *   Table pays one boolean check per write. A module (undo, an audit log)
     *   registers a real recorder in its provider's register().
     * - SessionTransport: how the session id travels. CookieTransport is PHP's
     *   native cookie behavior. Apps serving native/cookieless clients register a
     *   HeaderTransport (or a ChainSessionTransport) in bootstrap. See ADR 0005.
     */
    private function registerReplaceableDefaults(): void
    {
        $this->bindUnlessRegistered(ChangeRecorder::class, NullRecorder::class);
        $this->bindUnlessRegistered(SessionTransport::class, CookieTransport::class);
    }

    private function bindUnlessRegistered(string $abstract, string $concrete): void
    {
        if (!$this->container->has($abstract)) {
            $this->container->bind($abstract, $concrete);
        }
    }

    /**
     * Register the Mailer singleton (lazy — resolved on first use).
     */
    private function registerMailer(): void
    {
        $this->container->bind(Mailer::class, Mailer::class);
    }

    /**
     * Add global pipes (ErrorPipe, LogPipe) to the router.
     */
    private function registerGlobalPipes(): void
    {
        $this->router->addGlobalPipe($this->container->get(ErrorPipe::class));
        $this->router->addGlobalPipe($this->container->get(LogPipe::class));
    }

    /**
     * Load the application bootstrap file.
     */
    private function loadBootstrap(): void
    {
        require_once $this->appRoot . '/bootstrap.php'; // NOSONAR
    }

    /**
     * Run the providers' boot() phase.
     *
     * The app's `handlr_app()` is responsible for building the
     * `ServiceProviderRegistry` and calling `registerAll()` /
     * `applyEvents()` / `applyConfigDefaults()`. The Kernel handles the
     * runtime side: `bootAll()` first, then `applyRoutes()` AFTER the app's
     * own routes file has loaded so junctions exist for providers to fill.
     *
     * If the app hasn't bound a registry (older apps, or apps with no
     * providers), both phases are no-ops.
     */
    private function bootProviders(): void
    {
        if (!$this->container->has(ServiceProviderRegistry::class)) {
            return;
        }

        /** @var ServiceProviderRegistry $registry */
        $registry = $this->container->get(ServiceProviderRegistry::class);
        $registry->bootAll();
    }

    /**
     * Let providers register their routes, AFTER the app's `routes.php` has
     * declared any junctions they're meant to fill.
     */
    private function applyProviderRoutes(): void
    {
        if (!$this->container->has(ServiceProviderRegistry::class)) {
            return;
        }

        /** @var ServiceProviderRegistry $registry */
        $registry = $this->container->get(ServiceProviderRegistry::class);
        $registry->applyRoutes($this->router);
    }

    /**
     * Load the application route definitions.
     */
    private function loadRoutes(): void
    {
        $router = $this->router; // NOSONAR
        require_once $this->appRoot . '/app/routes.php'; // NOSONAR
    }
}
