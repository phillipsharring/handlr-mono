<?php

declare(strict_types=1);

/**
 * Boots the entire app the same way `public/index.php` does and asserts the
 * resulting route table is exactly what `app/routes.php` and the registered
 * service providers should produce together.
 *
 * Why this exists: routes are now split across `app/routes.php` (junction
 * declarations) and several `ServiceProvider::routes()` methods. This test
 * is the regression check that the refactor — and any future one — preserves
 * the route table without needing a database, an HTTP client, or any external
 * services.
 *
 * Each route is checked for: presence (method + normalized path), full pipe
 * class chain, and correct provider attribution. The conflict detector is
 * exercised separately on a fresh router so the test confirms the framework
 * feature is engaging — not just that the current routes happen not to
 * collide.
 */

use Handlr\Authentication\Pipes\RequireLoginPipe;
use Handlr\Authentication\Pipes\LoadCurrentUserPipe;
use Handlr\Session\StartSessionPipe;
use Handlr\Core\Kernel;
use Handlr\Core\Routes\Router;
use Handlr\Csrf\CorsPipe;
use Handlr\Csrf\EnsureCsrfTokenPipe;
use Handlr\Csrf\VerifyCsrfTokenPipe;
use Handlr\Csrf\VerifyOriginPipe;
use Handlr\Module\Auth\AuthServiceProvider;
use Handlr\Module\Auth\CheckBlockedPipe;
use Handlr\Module\Auth\EmailVerification\GetVerifyEmail;
use Handlr\Module\Auth\EmailVerification\PostResendVerification;
use Handlr\Module\Auth\Login\PostLoginAttempt;
use Handlr\Module\Auth\Logout\GetLogout;
use Handlr\Module\Auth\PasswordReset\PostForgotPassword;
use Handlr\Module\Auth\PasswordReset\PostResetPassword;
use Handlr\Module\Auth\Profile\GetProfile;
use Handlr\Module\Auth\Profile\PatchUpdateEmail;
use Handlr\Module\Auth\Profile\PatchUpdateName;
use Handlr\Module\Auth\Profile\PatchUpdatePassword;
use Handlr\Module\Auth\Profile\PatchUpdateUsername;
use Handlr\Module\Auth\RememberMe\RememberMePipe;
use Handlr\Module\Auth\Signup\PostSignup;
use Handlr\Module\Auth\Status\GetAuthStatus;
use Handlr\Module\Auth\Status\GetPublicConfig;

require_once dirname(__DIR__, 1) . '/../bootstrap.php';

// ── Pipe stacks the app declares as junctions in routes.php ──

const STACK_BASIC = [
    CorsPipe::class,
    VerifyOriginPipe::class,
];

const STACK_SESSION_ONLY = [
    CorsPipe::class,
    VerifyOriginPipe::class,
    StartSessionPipe::class,
];

const STACK_SESSION_FULL = [
    CorsPipe::class,
    VerifyOriginPipe::class,
    StartSessionPipe::class,
    RememberMePipe::class,
    LoadCurrentUserPipe::class,
    CheckBlockedPipe::class,
    EnsureCsrfTokenPipe::class,
    VerifyCsrfTokenPipe::class,
];

const STACK_AUTHED = [
    ...STACK_SESSION_FULL,
    RequireLoginPipe::class,
];

/**
 * The booted app's route table, read out of its Router. Built fresh for each
 * test (booting is cheap), so nothing is shared between tests.
 */
final class RoutesTestState
{
    public readonly \Handlr\Core\Container\Container $container;
    /** @var array<string, array{method: string, pattern: string, pipeClasses: array<int,string>}> */
    public readonly array $byKey;
    /** @var array<string, string> */
    public readonly array $origins;

    public function __construct()
    {
        $app = handlrApp();
        $this->container = $app->container;

        $router = new Router($this->container);
        new Kernel($this->container, $router, $app->root);

        // Pull internal state out of the Router via Reflection. The Router
        // intentionally doesn't expose a public accessor for $routes — it's
        // internal — but for an introspection test that's exactly what we need.
        $ref = new ReflectionClass($router);

        $routesProp = $ref->getProperty('routes');
        /** @var array<string, array<int, array{pattern: string, pipes: array}>> $routesByMethod */
        $routesByMethod = $routesProp->getValue($router);

        $originsProp = $ref->getProperty('routeOrigins');
        $this->origins = $originsProp->getValue($router);

        $byKey = [];
        foreach ($routesByMethod as $method => $methodRoutes) {
            foreach ($methodRoutes as $r) {
                $key = $method . ' ' . $r['pattern'];
                $byKey[$key] = [
                    'method'      => $method,
                    'pattern'     => $r['pattern'],
                    'pipeClasses' => array_map(
                        static fn($p) => is_string($p) ? $p : $p::class,
                        $r['pipes']
                    ),
                ];
            }
        }
        $this->byKey = $byKey;
    }
}

beforeEach(function () {
    $this->routes = new RoutesTestState();
});

// ── The expected route table ──

const EXPECTED_API_ROUTES = [
    // [method, path, pipe-stack, owning origin]
    ['GET',   '/api/config/public',            [...STACK_SESSION_FULL, GetPublicConfig::class],       AuthServiceProvider::class],
    ['GET',   '/api/auth/me',                  [...STACK_SESSION_FULL, GetAuthStatus::class],         AuthServiceProvider::class],
    ['POST',  '/api/auth/login',               [...STACK_SESSION_FULL, PostLoginAttempt::class],      AuthServiceProvider::class],
    ['POST',  '/api/auth/signup',              [...STACK_SESSION_FULL, PostSignup::class],            AuthServiceProvider::class],
    ['GET',   '/api/auth/logout',              [...STACK_SESSION_FULL, GetLogout::class],             AuthServiceProvider::class],
    ['POST',  '/api/auth/forgot-password',     [...STACK_SESSION_FULL, PostForgotPassword::class],    AuthServiceProvider::class],
    ['POST',  '/api/auth/reset-password',      [...STACK_SESSION_FULL, PostResetPassword::class],     AuthServiceProvider::class],
    ['GET',   '/api/auth/verify-email',        [...STACK_SESSION_FULL, GetVerifyEmail::class],        AuthServiceProvider::class],
    ['POST',  '/api/auth/resend-verification', [...STACK_AUTHED,       PostResendVerification::class], AuthServiceProvider::class],
    ['GET',   '/api/profile',                  [...STACK_AUTHED,       GetProfile::class],            AuthServiceProvider::class],
    ['PATCH', '/api/profile/name',             [...STACK_AUTHED,       PatchUpdateName::class],       AuthServiceProvider::class],
    ['PATCH', '/api/profile/username',         [...STACK_AUTHED,       PatchUpdateUsername::class],   AuthServiceProvider::class],
    ['PATCH', '/api/profile/email',            [...STACK_AUTHED,       PatchUpdateEmail::class],      AuthServiceProvider::class],
    ['PATCH', '/api/profile/password',         [...STACK_AUTHED,       PatchUpdatePassword::class],   AuthServiceProvider::class],
];

// ── Tests ──

it('boots the app without throwing', function () {
    expect($this->routes->byKey)->not->toBeEmpty();
});

it('registers the root view-pipe route', function () {
    expect($this->routes->byKey)->toHaveKey('GET /');
});

it('registers every expected API route with the correct pipe chain', function () {
    foreach (EXPECTED_API_ROUTES as [$method, $path, $expectedPipes, $_origin]) {
        $key = "$method $path";

        expect($this->routes->byKey)->toHaveKey($key);
        expect($this->routes->byKey[$key]['pipeClasses'])->toBe($expectedPipes);
    }
});

it('attributes each route to the correct origin (app or provider)', function () {
    foreach (EXPECTED_API_ROUTES as [$method, $path, $_pipes, $expectedOrigin]) {
        $key = "$method $path";
        expect($this->routes->origins)->toHaveKey($key);
        expect($this->routes->origins[$key])->toBe($expectedOrigin);
    }
});

it('does not register any routes beyond the expected set', function () {
    $expectedKeys = array_map(
        static fn($e) => $e[0] . ' ' . $e[1],
        EXPECTED_API_ROUTES
    );
    $expectedKeys[] = 'GET /'; // root view-pipe, intentionally omitted from EXPECTED_API_ROUTES

    $unexpected = array_diff(array_keys($this->routes->byKey), $expectedKeys);
    expect($unexpected)->toBe([]);
});

it('throws on a duplicate route registration (conflict detector engaged)', function () {
    $freshRouter = new Router($this->routes->container);
    $freshRouter->get('/dupe', []);

    expect(fn() => $freshRouter->get('/dupe', []))
        ->toThrow(RuntimeException::class, 'already registered');
});
