<?php

/**
 * Web Application Entrypoint
 *
 * The public-facing entrypoint for the Handlr application. All HTTP requests
 * should be routed to this file via your web server configuration.
 *
 * This file:
 * - Loads the bootstrap to initialize the app container and config
 * - Creates the Router and Kernel instances
 * - Builds a Request from PHP superglobals (RequestFactory, which applies app.trusted_proxy_hops)
 * - Dispatches the request through the router pipeline
 * - Sends the response back to the client
 * - Handles uncaught exceptions with appropriate error responses
 *
 * @example Apache .htaccess configuration
 * ```apache
 * RewriteEngine On
 * RewriteCond %{REQUEST_FILENAME} !-f
 * RewriteCond %{REQUEST_FILENAME} !-d
 * RewriteRule ^ index.php [L]
 * ```
 *
 * @example Nginx configuration
 * ```nginx
 * location / {
 *     try_files $uri $uri/ /index.php?$query_string;
 * }
 *
 * location ~ \.php$ {
 *     fastcgi_pass unix:/var/run/php/php-fpm.sock;
 *     fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
 *     include fastcgi_params;
 * }
 * ```
 *
 * @example PHP built-in server (development)
 * ```bash
 * php -S localhost:8000 -t public
 * ```
 */

require_once __DIR__ . '/../bootstrap.php';

use Handlr\Core\Kernel;
use Handlr\Core\RequestFactory;
use Handlr\Core\Response;
use Handlr\Core\Routes\Router;

try {
    $app = handlrApp();
    $kernel = new Kernel($app->container, new Router($app->container), $app->root);

    $request = $app->container->get(RequestFactory::class)->fromGlobals();

    $response = $kernel->getRouter()->dispatch($request, new Response());
    $response->send();
} catch (Throwable $e) {
    // Last resort: something failed before or outside the ErrorPipe (bootstrap,
    // config, the container). The container may not exist yet, so this reads
    // the env directly, with the same fail-closed rule as Handlr\Config\Environment:
    // details only when APP_DEBUG=true AND APP_ENV is set to something other
    // than production.
    error_log('Uncaught exception: ' . get_class($e) . ': ' . $e->getMessage());

    $appEnv = strtolower(trim((string) ($_ENV['APP_ENV'] ?? 'production')));
    $isDebug = ($_ENV['APP_DEBUG'] ?? 'false') === 'true'
        && $appEnv !== ''
        && $appEnv !== 'production';

    $errorData = [
        'status' => 'error',
        'code' => 'SERVER_ERROR',
        'message' => $isDebug ? $e->getMessage() : 'Something bad happened.',
    ];

    if ($isDebug) {
        $errorData['debug'] = [
            'exception' => get_class($e),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => explode("\n", $e->getTraceAsString()),
        ];
    }

    (new Response)->withJson($errorData, Response::HTTP_SERVER_ERROR)->send();
}
