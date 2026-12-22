# Changelog

`phillipsharring/handlr-app` is the full-stack app skeleton (the `composer create-project`
target). It co-versions in lockstep with the framework; this file records changes to the
**skeleton itself**. Full commit-level detail is in git history.

## 0.25.2 (unreleased)

- **`phpunit.xml` runs `tests/Unit` too.** It listed only `tests/Feature`, so the tests
  `make:handler` and `make:scaffold` write (to `tests/Unit/`) didn't run with
  `composer run test`. An empty `tests/Unit/` ships with the skeleton, since Pest stops
  on a suite folder that doesn't exist.

## 0.25.1

Sign-in comes from [handlr-module-auth](https://github.com/phillipsharring/handlr-module-auth)
(ADR 0006, step 3). A new app gets the auth code by version, not by copy.

- **Backend:** requires `phillipsharring/handlr-module-auth` and lists its
  `AuthServiceProvider`. `app/Auth/`, `app/Profile/` and most of `app/Users/` are gone;
  `routes.php` takes `RememberMePipe` and `CheckBlockedPipe` from the module.
- **Migrations:** the skeleton keeps `sessions` and a barebones `users` (id and
  timestamps). The module's migrations add the sign-in columns and the other tables.
- **Config:** `app.name` and `app.url` (`APP_NAME`, `APP_URL`), which the module uses in
  email links, and an `auth` section for the module's settings.
- **Seeds** use the module's table classes; the `admin` role and `admin.access` are still
  seeded here.
- **Frontend:** depends on `@phillipsharring/handlr-module-auth` and lists `auth` in
  `site.config.js`; the login, signup, forgot-password, reset-password, verify-email and
  profile pages and the `auth/` components come from it. The admin pages stay.
- **Tests:** `AuthFlowTest` is gone (the module tests its own flows);
  `tests/Feature/Auth/SignInTest.php` checks that the skeleton's schema works with it.
  `HandlerBoundaryTest` skips its "finds handlers" check while `app/` has none.

## 0.24.0

- **`handlrApp()` replaces `handlr_app()`** in `bootstrap.php`. It returns a
  `Handlr\Core\Application` (`->container`, `->config`, `->registry`, `->root`) and builds
  a new one per call; the memoizing `static $app` is gone. It loads config with
  `ConfigLoader`, and loads `.env` only when there is one.
- **`public/index.php`** builds `new Kernel(...)` and gets the request from
  `RequestFactory`.
- **Cookies go through the response.** `AuthCookies` reads the remember-me cookie from the
  `Request` and sets or clears it on the `Response` (`withRememberToken()`,
  `withoutRememberToken()`), using the framework's `Cookies` for the flags. It no longer
  calls `setcookie()` or configures the session cookie; the framework does that, so
  `bootstrap.php` no longer calls `configureSession()`.
- **`app.trusted_proxy_hops`** in `config.php`, from `TRUSTED_PROXY_HOPS` (0 locally), for
  `Request::clientIp()`.
- **DB-backed tests.** `tests/bootstrap.php` points the suite at `<your db>_test`, creates
  it, and migrates it fresh each run; `tests/TestCase.php` extends
  `Handlr\Testing\TestCase` with a rolled-back transaction per test.
  `tests/Feature/Auth/AuthFlowTest.php` covers signup, login, remember-me and logout
  through their pipes. Also a `phpunit.xml`, so Pest doesn't generate one at runtime
  (which fails on CI runners).
- `RoutesTest` builds the route table per test instead of caching it in static state.

## 0.23.0

- Every handler and listener declares `handle(HandlerInput $input)` (or a specific input
  class plus `HandlerInput`), with no `array`.
- **Handlers stay below HTTP.** Signup, login and logout no longer touch the session or
  cookies; their pipes do. `LoginHandler` returns a new remember-me token in
  `meta['remember_token']` and `PostLoginAttempt` sets the cookie. `LogoutHandler`
  takes a `LogoutInput` (the user) and forgets their token; `GetLogout` clears the cookie
  and ends the session. New `tests/Feature/HandlerBoundaryTest.php` fails when a handler
  or listener takes `Request`, `Response`, `SessionInterface` or `AuthCookies`, or uses a
  superglobal or a header/cookie/session function.
- **`App\Auth\AuthCookies`**: one place for the remember-me cookie and PHP's session
  cookie flags (`bootstrap.php` calls `configureSession()`: HttpOnly, SameSite=Lax).
  Secure comes from `Environment` (everything but `local` and `testing`), not
  `$_SERVER['HTTPS']`, which is never "on" behind a proxy that ends TLS.
- **`App\Auth\RememberTokens`**: remember-me tokens are stored as their SHA-256, never
  raw. Tokens issued before this don't match; those users log in once more. A blocked
  account is no longer signed in by its cookie.

## 0.21.0

### Changed

- **Production is the default environment.** `config.php` (and `bootstrap.php`)
  treat a missing `APP_ENV` as `production`, so exception details stay hidden unless you
  set `APP_ENV=local` (as `.env.example` does). An app made before 0.21: change
  `$_ENV['APP_ENV'] ?? 'local'` to `?? 'production'` in `app/config.php`.
- **`public/index.php`'s last-resort error handler stops leaking.** It sent the
  exception message to the client everywhere and the trace outside production. It now
  sends `SERVER_ERROR` with "Something bad happened.", and the details only when
  `APP_DEBUG=true` and `APP_ENV` isn't `production`.
- **Pipes call `Presenter::error()`** (was `invariantError()`), and so do the
  `make:scaffold` pipe stubs.
- **Tailwind scans `backend/resources/views/`**, so classes used in server-rendered
  views get built. For an app made before 0.21, add to `frontend/src/styles/style.css`:
  `@source "../../../backend/resources/views/**/*.php";`
- **Uses the framework's new authentication and permission names** (`CurrentUser`,
  `LoadCurrentUserPipe`, `RequireLoginPipe`, `Handlr\Session\StartSessionPipe`,
  `Handlr\Permissions\...`). See the backend CHANGELOG for the full table. The app's
  own `App\Auth` folder (login, signup, password reset) is unchanged for now.
- **Migrations only go forward.** The `migrate` script runs `migrate.php up` (no batch
  count), `migrate:rollback` is gone, and the skeleton's own migrations no longer have
  `down()` methods. The backend README lists the database commands without rollback.
- **The skeleton's inputs extend `ValidatedInput`** (Signup, Login, ForgotPassword,
  ResetPassword, Profile, User). Each drops its constructor and the two plumbing methods,
  and copies values in from `sanitized()` after validation passes.

### Fixed

- **Sanitizing rules now reach the handlers.** The inputs used to copy raw request values
  in their constructors, so `string|trim` validated a username but the handler still got
  `'  bob  '`. Values now come from the validator, trimmed. Passwords are untouched.

## 0.20.2

### Fixed

- **The home page logo shows.** `index.html` pointed at `/images/handlr.png`, which the
  skeleton never shipped. The logo is now `frontend/public/img/handlr.png`, at `/img/handlr.png`.
- **No PHP 8.5+ deprecation notices from `RoutesTest`.** It called
  `ReflectionProperty::setAccessible()`, which does nothing since PHP 8.1 and is deprecated
  since 8.5.

## 0.20.1

### Fixed

- **`backend/.env.example` ships with the skeleton.** The backend `.gitignore` pattern `.env*`
  also matched the example, so it was never committed and `create-project` had no
  `backend/.env` to create. The `.gitignore` now keeps `.env.example`.
- **`symfony/console` is `^7.4 || ^8.0`**, to match the framework.

## 0.20.0

- **Installs on PHP 8.6.** `pestphp/pest` is now `^5.4` (no Pest 4 release allows 8.6),
  and `symfony/console` accepts `^7.0 || ^8.0`. Needs the matching handlr-backend.
- **`create-project` cleans up after itself.** A new `scripts/post-create.php` runs last:
  it creates `backend/.env` from `backend/.env.example`, trims the root `composer.json`
  to the `check` script, and removes the root `composer.lock` and `vendor/`.
  `CHANGELOG.md` is no longer copied into new apps.

## 0.19.0

Lockstep bump. No functional changes to the app skeleton this release.

## 0.18.0

### Changed

- **Component overrides renamed for handlr-build 0.18:** every `<component file="...">`
  in the layouts and admin pages is now `<component hb-file="...">`. Apps made from an
  earlier skeleton need the same rename when they move to handlr-build 0.18; the old
  form fails the build with an error saying so.

## 0.16.0

Lockstep bump — framework pins raised to `^0.16.0`. No skeleton changes this release.

## 0.7.0 – 0.15.1

Skeleton established and stabilized as the `composer create-project` target:

- Wired `packages/app` as the `handlr-app` full-app skeleton (backend + frontend halves).
- Removed A/B testing from the core skeleton (it became the optional `handlr-module-ab`).
- Extracted the demo `examples` package out of the skeleton.
- Scaffold-freshness fixes: dev-command docs, framework/manifest pin corrections, a
  consumer-side `composer check`, and lockstep framework-pin bumps each release.

Otherwise version bumps only, co-versioned with the framework.
