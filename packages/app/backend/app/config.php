<?php

/**
 * Application Configuration
 *
 * Returns the configuration array for the Handlr application. Configuration values
 * are loaded from environment variables with sensible defaults for local development.
 *
 * This file is loaded by the bootstrap via Handlr\Config\ConfigLoader and the
 * values are made available through the DI container.
 *
 * @example Loading config
 * ```php
 * $config = (new ConfigLoader())->load(HANDLR_APP_APP_PATH . '/config.php', $container);
 * $dsn = $config->get('database.dsn');
 * ```
 *
 * @example Reading config from a service
 * ```php
 * public function __construct(private readonly Config $config) {}
 * $isDebug = $this->config->get('app.debug');
 * ```
 *
 * @return array{
 *     app: array{name: string, url: string, env: string, debug: bool, trusted_proxy_hops: int, providers: list<class-string>},
 *     auth: array<string, mixed>,
 *     database: array{dsn: string, user: string, password: string, options: array}
 * }
 */
return [
    'app' => [
        // Both fail closed: no APP_ENV means production, and debug output
        // (exception details on a 500) never shows in production, even with
        // APP_DEBUG=true. See Handlr\Config\Environment.
        'name' => $_ENV['APP_NAME'] ?? 'My Handlr App',
        // Where the frontend is served; links in email (verify, reset) start here.
        'url' => $_ENV['APP_URL'] ?? 'http://localhost:5173',
        'env' => $_ENV['APP_ENV'] ?? 'production',
        'debug' => ($_ENV['APP_DEBUG'] ?? 'false') === 'true',
        // How many proxies stand in front of the app (CloudFront: 1; CloudFront
        // then a load balancer: 2). Request::clientIp() uses it to find the
        // visitor in X-Forwarded-For without trusting what a client sends.
        // 0 (no proxies) locally.
        'trusted_proxy_hops' => $_ENV['TRUSTED_PROXY_HOPS'] ?? '0',
        // Service providers run during bootstrap. Order matters: each provider's
        // register() phase runs in declared order, then every boot() runs in
        // declared order. To disable a module, comment its provider out.
        'providers' => [
            // Accounts and sign-in: signup, login, remember-me, password
            // reset, email verification, profile. Its settings go under
            // `auth` below; see the module's README.
            Handlr\Module\Auth\AuthServiceProvider::class,
        ],
    ],
    // handlr-module-auth: set only what you change. Every key, with its
    // default, is in Handlr\Module\Auth\AuthConfig::DEFAULTS.
    'auth' => [
        // 'redirect_after_login' => '/',
        // 'signup' => ['username_required' => true, 'send_verification' => true],
    ],
    'mail' => [
        'transport' => $_ENV['MAIL_TRANSPORT'] ?? 'smtp',
        'host' => $_ENV['MAIL_HOST'] ?? '127.0.0.1',
        'port' => $_ENV['MAIL_PORT'] ?? 1025,
        'region' => $_ENV['MAIL_REGION'] ?? 'us-east-1',
        'from_address' => $_ENV['MAIL_FROM_ADDRESS'] ?? 'noreply@example.com',
        'from_name' => $_ENV['MAIL_FROM_NAME'] ?? 'Handlr App',
    ],
    'database' => [
        'dsn' => $_ENV['DB_DSN'],
        'user' => $_ENV['DB_USER'],
        'password' => $_ENV['DB_PASSWORD'],
        'options' => [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ],
    ],
];
