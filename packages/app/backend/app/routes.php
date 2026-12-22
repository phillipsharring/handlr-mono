<?php

/**
 * Application Routes
 *
 * @var Router $router The router instance provided by the Kernel
 *
 * This file declares the cross-cutting pipe stacks (CORS, session, CSRF, auth)
 * once and exposes them as named JUNCTIONS that service providers can attach
 * routes to. The actual route registrations live in each domain's
 * ServiceProvider::routes() (handlr-module-auth's for sign-in and profile), so
 * adding a module means listing its provider in config.php, not editing this
 * file. RememberMePipe and CheckBlockedPipe below come from the auth module.
 *
 * Junctions declared here:
 *   - api.basic   → /api with [Cors, VerifyOrigin]
 *                   For stateless endpoints that only need CORS + origin
 *                   verification — no session, no CSRF, no auth (e.g. demo
 *                   endpoints, public health checks).
 *   - api.public  → /api with [Cors, VerifyOrigin, StartSession]
 *                   For session-only public endpoints (e.g. A/B test capture).
 *   - api.session → /api with [Cors, VerifyOrigin, StartSession, RememberMe,
 *                              SessionAuth, CheckBlocked, EnsureCsrf, VerifyCsrf]
 *                   For routes that need the full session/CSRF stack but no
 *                   auth requirement (login, signup, password reset, etc.).
 *   - api.authed  → api.session + RequireAuth
 *                   For authenticated routes (profile, resend-verification).
 *   - api.admin   → api.authed + `/admin` prefix + RequirePermission('admin.access')
 *                   For admin-gated routes. Modules attach their admin CRUD
 *                   here via intoJunction('api.admin').
 *
 * Only routes that don't belong to a domain (e.g. the root view-pipe) live
 * in this file directly. Everything else — including optional modules like
 * A/B testing — attaches to a junction from its own ServiceProvider.
 */

use Handlr\Authentication\Pipes\RequireLoginPipe;
use Handlr\Permissions\Pipes\RequirePermissionPipe;
use Handlr\Authentication\Pipes\LoadCurrentUserPipe;
use Handlr\Session\StartSessionPipe;
use Handlr\Core\Routes\Router;
use Handlr\Csrf\CorsPipe;
use Handlr\Csrf\EnsureCsrfTokenPipe;
use Handlr\Csrf\VerifyCsrfTokenPipe;
use Handlr\Csrf\VerifyOriginPipe;
use Handlr\Module\Auth\CheckBlockedPipe;
use Handlr\Module\Auth\RememberMe\RememberMePipe;
use Handlr\Pipes\ViewPipe;

/** @var Router $router */

// ── Public pages ──
$router->get('/', [new ViewPipe('home')]);

// ── API pipe stacks + junctions ──
$router->group('/api', [CorsPipe::class, VerifyOriginPipe::class])

    // ── Bare /api (no session, no CSRF, no auth) ──
    // Junction: api.basic — for stateless endpoints that only need the
    // CORS + origin checks the parent /api group already provides.
    ->junction('api.basic')

    // ── Session-only (no auth, no CSRF) ──
    // Junction: api.public — for session-only public endpoints. Providers
    // attach here (e.g. the A/B module's assignment/capture routes).
    ->through([StartSessionPipe::class])
        ->junction('api.public')
    ->end()

    // ── Full session + CSRF (no auth required) ──
    // Junction: api.session — providers attach login/signup/etc. here.
    ->through([
        StartSessionPipe::class,
        RememberMePipe::class,
        LoadCurrentUserPipe::class,
        CheckBlockedPipe::class,
        EnsureCsrfTokenPipe::class,
        VerifyCsrfTokenPipe::class,
    ])
        ->junction('api.session')

        // ── Authenticated routes ──
        // Junction: api.authed — providers attach profile/etc. here.
        ->through([RequireLoginPipe::class])
            ->junction('api.authed')

            // ── Admin-gated routes ──
            // Junction: api.admin — api.authed + `/admin` prefix +
            // RequirePermissionPipe('admin.access'). Modules (e.g. the A/B
            // module's test CRUD) attach here via intoJunction('api.admin')
            // and inherit the admin gate — they stay permission-agnostic.
            // RequirePermissionPipe takes string|array (ANY-of), so an app
            // that needs a richer scheme can widen the gate here.
            ->group('/admin', [new RequirePermissionPipe('admin.access')])
                ->junction('api.admin')
            ->end() // /admin
        ->end()

    ->end()
->end();
