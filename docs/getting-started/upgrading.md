# Upgrading an App

Handlr is pre-1.0, so a minor release (0.20 to 0.21) can break things. Every package's
CHANGELOG says what changed; this page is the checklist that turns those notes into work
on an app. Go through it version by version, from the one your app is on to the one
you're moving to.

## The routine

1. **Branch.** `git checkout -b upgrade-handlr-0.21`.
2. **Raise the pins, all together.** The packages are co-versioned in lockstep, so move
   them as a set:
   - `backend/composer.json`: `phillipsharring/handlr-backend` (and any
     `handlr-module-*`).
   - `frontend/package.json`: `@phillipsharring/handlr-build`,
     `@phillipsharring/handlr-frontend` (and any `@phillipsharring/handlr-module-*`).
3. **Install.** `composer update 'phillipsharring/*'` in `backend/`, `npm install` in
   `frontend/`.
4. **Work through the version sections below**, oldest first. Each one has a
   **Required** list (the app breaks without it) and a **Check** list (it might break,
   depending on what the app does).
5. **Run everything.** Backend tests, `npm run build`, then click through the app: log
   in, log out, submit a form with a mistake in it, hit an admin page as a non-admin, and
   load a missing record.
6. **Check the server's `.env`** before you deploy (see 0.21 below). It isn't in git, so
   no diff will remind you.

The searches below use `rg` (ripgrep), run from the app's root. `grep -rn` works too.

## 0.25

Backend only. Validation rules and sanitizers are found through service providers
(ADR 0007), and the `Validator` keeps no state. Inputs that use `runValidation()` and
`$this->sanitized()` don't change.

### Required

**The factories are gone, and `Validator` takes two arguments.** Anything that builds
a `Validator` by hand, or uses `RuleValidatorFactory` or `SanitizerFactory`, gets the
`Validator` from the container instead (tests:
`new Validator(new NamespaceResolver(), new Container())`).

```bash
rg -n 'new Validator\(|RuleValidatorFactory|SanitizerFactory' backend
```

**`Validator::validate()` returns a `ValidationResult`.** Code that called
`$validator->errors()`, `->sanitized()` or `->isValid()` afterwards reads them from the
result.

```bash
rg -n '\$validator->(errors|sanitized|isValid)\(' backend
```

**A custom rule class** moves to a namespace a provider declares in `namespaces()`
(`['rules' => ['App\\Validation\\Rules\\']]`), implements `sanitizer()` (extending
`BaseRule` gives you `null`), and can't share a name with a framework rule.

### Check

**`unique` and `exists`** take `'unique|users,email'` (table, then column). They never
worked before, so an app that relied on them was relying on a check that didn't run.

```bash
rg -n "'(unique|exists)" backend/app
```

**Rules after a sanitizing rule keep its value.** In `['string|trim', 'in|a,b']` the
value comes out trimmed now; before, it came out raw.

**`$this->sanitized()` before `runValidation()` throws** instead of returning null.

## 0.24

Backend only. Cookies and the client IP move into the framework, there's a testing kit,
and the last statics around bootstrapping go. The deprecated names keep working until
0.25, so most of this can be done over time.

### Required

**`Kernel::getContainer()` is gone.** Nothing should reach the container statically:
inject the service instead.

```bash
rg -n 'Kernel::getContainer' backend
```

**`CurrentUser::setUserId('')` throws.** An empty id used to count as signed in. Test
suites that "signed out" this way (reuselists' `TestCase` did) use `clear()`.

```bash
rg -n "setUserId\(''\)|setUserId\(\"\"\)" backend
```

**Environments on plain `http://` must be called `local` or `testing`.** The XSRF-TOKEN
cookie (and the session cookie) are now Secure everywhere else, and a browser drops a
Secure cookie over plain HTTP, so CSRF checks would fail. This was already true of the
skeleton's remember-me cookie. Production is unaffected, except that the XSRF-TOKEN
cookie is now Secure there too, which it should always have been.

### Check

**The entrypoint.** In `public/index.php`, replace `Kernel::getInstance(...)` with
`new Kernel($container, $router, HANDLR_APP_ROOT)`, and `Request::fromGlobals()` with
`$container->get(RequestFactory::class)->fromGlobals()`. Tests that boot a Kernel change
the same way.

```bash
rg -n 'Kernel::getInstance|Request::fromGlobals|Loader::load' backend
```

**`handlr_app()` to `handlrApp()`.** In `bootstrap.php`, rename it, drop the
`static $app` memo, load config with `(new ConfigLoader())->load(...)`, and return
`new Application($container, $config, $registry, HANDLR_APP_ROOT)`; callers read
`$app->container` instead of `$app['container']`. Compare with a fresh skeleton's
`bootstrap.php`. The `migrate` and `seed` scripts read either name until 0.25.

`handlrApp()` builds a whole new app on every call, so only entry points call it (the
front controller, a CLI script, the test bootstrap), once. App code that calls
`handlr_app()` to reach the container (reuselists' `StripeService` does) was leaning on
the memo as a service locator: take those dependencies through the constructor instead,
before renaming.

```bash
rg -n 'handlr_app\(' backend
```

**The client IP.** Replace the app's `ClientIp::get()` (and `TurnstileVerifier::clientIp()`)
with `$request->clientIp()` in the pipe, and set `app.trusted_proxy_hops` from
`TRUSTED_PROXY_HOPS`: `1` behind CloudFront, which matches what `ClientIp::get()` did
(the last `X-Forwarded-For` entry), and `0` locally.

```bash
rg -n 'ClientIp::get|clientIp\(\)|HTTP_X_FORWARDED_FOR|REMOTE_ADDR' backend/app
```

**Cookies.** `setcookie()` and `$_COOKIE` belong to the framework now. Read with
`$request->cookie($name)`; set with `$response->withCookie($cookies->make(...))`; delete
with `$response->withCookie($cookies->forget($name))`, injecting `Handlr\Core\Cookies`.
The skeleton's `AuthCookies` shows the shape (`withRememberToken()`,
`withoutRememberToken()`). Once nothing sets the session cookie flags itself,
`AuthCookies::configureSession()` and its call in `bootstrap.php` can go: the framework
sets them.

```bash
rg -n 'setcookie|\$_COOKIE|configureSession|session\.cookie_' backend
```

**Tests.** `Handlr\Testing\TestCase` can replace a hand-written base class: see the
skeleton's `tests/TestCase.php`, `tests/bootstrap.php` and `tests/Feature/Auth/`. Its
`ArraySession` can replace an app's own. If the app has no `phpunit.xml`, add one: without
it Pest generates a config at runtime, and that fails on GitHub runners.

## 0.23

Backend only. A handler takes one shape now: a `HandlerInput`. See
[Principles](/principles) for why.

### Required

**`dispatch()` won't take an array.** It takes a `HandlerInput`, and the payload is no
longer optional.

```bash
rg -n "dispatch\('[^']+',\s*\[" backend/app
rg -n "dispatch\('[^']+'\)" backend/app
```

Make an event class that implements `HandlerInput`, like the skeleton's
`UserLoggedInEvent`, and dispatch that.

### Check

**Handlers that still get arrays.** These keep working for now: a handler that declares
`array|HandlerInput $input` still loads, because PHP lets a class accept more than its
interface asks for. They break the day someone narrows that handler, so fix them while
you're here.

```bash
rg -n -- '->handle\(\[' backend/app
rg -n -- '->handle\(\)' backend/app
rg -n '\$input\[' backend/app
rg -n 'is_array\(\$input' backend/app
```

- `$handler->handle(['id' => $id])`: give the handler a small input class and pass
  that: `$handler->handle(new DeleteThingInput(['id' => $id]))`. Read `$input->id` in
  the handler instead of `$input['id']`.
- `$handler->handle()` with no argument (the skeleton's `GetLogout` did this): pass
  `new NoInput()` (`Handlr\Handlers\NoInput`), and drop the handler's `= []` default.
  For logout specifically, see the next item: it ends up with a real input.
- A handler reading `$input['...']` is getting an array from somewhere, even if the
  first search missed it (an array built first and passed in a variable).

Then narrow signatures to `HandlerInput $input` as you touch them. Don't narrow a
handler in a module that still supports older framework versions: on 0.22 and below,
the interface requires the `array`.

**Handlers that touch the session or cookies.** Not required by the framework, but the
skeleton no longer does it, and its `HandlerBoundaryTest` fails on it (see
[Principles](/principles#business-logic-doesn-t-know-about-http)).

```bash
rg -n 'SessionInterface|setcookie|\$_COOKIE|\$_SESSION|\$_SERVER' backend/app -g '*Handler.php' -g '*Listener.php'
```

In the skeleton's auth code that was signup, login and logout. Compare the app against
a fresh skeleton's `app/Auth/`:

- **New:** `AuthCookies` (cookie flags, set and clear the remember-me cookie, session
  cookie settings), `RememberTokens` (issue, look up and forget a token; stores its
  SHA-256, never the token), `Logout/LogoutInput`.
- **Moved to the pipes:** `PostSignup` and `PostLoginAttempt` start the session;
  `PostLoginAttempt` sets the remember-me cookie from the handler's
  `meta['remember_token']`; `GetLogout` passes the user to `LogoutHandler`, then clears
  the cookie and ends the session.
- **`bootstrap.php`** calls `AuthCookies::configureSession()` after config loads, so
  PHP's session cookie is HttpOnly, SameSite=Lax, and Secure outside `local` and
  `testing`.
- **Cookies are Secure by environment now, not by `$_SERVER['HTTPS']`,** which is never
  "on" behind a proxy or CDN that ends TLS. Check the server's `APP_ENV`.
- **Remember-me tokens are stored hashed.** Tokens issued before the upgrade don't
  match, so everyone who ticked "remember me" logs in once more.

Copy the boundary test into `tests/Feature/` too, so it stays fixed.

## 0.22

Frontend only. If the app imports `@phillipsharring/handlr-frontend/init`, most of this
is already handled; the attribute changes still need a look.

### Required

**Leftover defaults are gone.** Two attributes had defaults that came from one app:

```bash
rg -n 'data-search-target' frontend
rg -n 'data-sortable' frontend
```

- A `data-search-target` input with no `data-search-endpoint` used to search
  `/api/series`. Now it searches the target's own `hx-get`. Add
  `data-search-endpoint="/api/series"` where that's what it meant.
- A `data-sortable` container with no `data-sortable-key` used to send
  `{"locations": [...]}`. Now it sends `{"items": [...]}`. Add
  `data-sortable-key="locations"`, or change the backend to read `items`.

**`data-refresh-click` is gone.** Rename it to `data-refresh-target`.

```bash
rg -n 'data-refresh-click' frontend
```

### Check

**Does the app import `./init`?**

```bash
rg -n "handlr-frontend/init" frontend/src
```

If it does (the skeleton does), nothing else changes. If it only imports from the
barrel, the barrel no longer wires anything when imported: no CSRF header, no auth
check, no modal close buttons, no nav highlighting. Import `./init`, or call the init
functions it needs, `initCsrf()` first (see
[Runtime](/frontend/runtime#the-two-entry-points)).

## 0.21

The biggest release so far: names got clearer, errors got a code, and debug output got
locked down. Upgrade the backend and frontend together.

### Required

**Environment and config.** Exception details used to reach the client. Now they show
only when `APP_DEBUG=true` **and** `APP_ENV` is set to something other than `production`,
and a missing `APP_ENV` counts as production.

- In `backend/app/config.php`, change the `env` default to production:

  ```php
  'env' => $_ENV['APP_ENV'] ?? 'production',
  ```

- On the **production server**, set `APP_ENV=production` and `APP_DEBUG=false` (or leave
  `APP_ENV` out). Your local `.env` keeps `APP_ENV=local`.
- In `backend/public/index.php`, replace the `catch (Throwable $e)` block at the bottom.
  The old one sent the exception message to the client in every environment:

  ```php
  } catch (Throwable $e) {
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
  ```

**Renames.** Find and replace these across `backend/` (longest names first):

| Before | After |
|---|---|
| `Handlr\Auth\AuthContext` | `Handlr\Authentication\CurrentUser` |
| `Handlr\Auth\Pipes\SessionAuthPipe` | `Handlr\Authentication\Pipes\LoadCurrentUserPipe` |
| `Handlr\Auth\Pipes\RequireAuthPipe` | `Handlr\Authentication\Pipes\RequireLoginPipe` |
| `Handlr\Auth\UnauthorizedException` | `Handlr\Authentication\NotLoggedInException` |
| `Handlr\Auth\Pipes\StartSessionPipe` | `Handlr\Session\StartSessionPipe` |
| `Handlr\Auth\AuthorizationService` | `Handlr\Permissions\PermissionService` |
| `Handlr\Auth\AuthorizedUser`, `AuthSubject` | `Handlr\Permissions\UserPermissions` |
| `Handlr\Auth\PermissionsProviderInterface` | `Handlr\Permissions\PermissionsProviderInterface` |
| `Handlr\Auth\Pipes\RequirePermissionPipe` | `Handlr\Permissions\Pipes\RequirePermissionPipe` |
| `Handlr\Auth\Pipes\RequireAllPermissionsPipe` | `Handlr\Permissions\Pipes\RequireAllPermissionsPipe` |
| `PermissionService::subject()` / `require()` | `forCurrentUser()` / `requireForCurrentUser()` |
| `->resolves(` | `->loads(` |
| `Handlr\Resolution\...` | `Handlr\RecordLoading\...` |
| `ResolutionRegistry` | `RecordRegistry` |
| `ResolvePipe` | `LoadRecordPipe` |
| `Resolver::resolve()` / `TableResolver` | `RecordLoader::load()` / `TableRecordLoader` |
| `Handlr\Invariants\Invariant` | `Handlr\Preconditions\Precondition` |
| `Handlr\Invariants\Violation` | `Handlr\Preconditions\Violation` |
| `invariantError(` | `error(` |
| `Handlr\Validation\Sanitizers\OutputSanitizer` | `Handlr\Views\Escape` |
| `dispatchNow(` | `dispatch(` |
| `protected array $computed` (in Records) | `protected array $readOnly` |
| `computedColumns()` | `readOnlyColumns()` |

Then the short class names (`AuthContext` to `CurrentUser`, and so on).

```bash
rg -n 'Handlr\\Auth\\|AuthContext|SessionAuthPipe|RequireAuthPipe|AuthorizationService' backend/app backend/tests
rg -n 'resolves\(|ResolutionRegistry|Handlr\\Resolution|Handlr\\Invariants|invariantError' backend/app backend/tests
rg -n 'OutputSanitizer|dispatchNow|\$computed|computedColumns' backend/app backend/resources backend/tests
```

**`Escape::js()` adds its own quotes.** It now returns a complete JS literal, so drop the
quotes around it: `"<?= OutputSanitizer::js($x) ?>"` becomes `<?= Escape::js($x) ?>`.

```bash
rg -n 'js\(' backend/resources
```

**Migrations.** In `backend/composer.json`, the `migrate` script loses its trailing `1`
(`migrate.php up 1` is now an error), and the `migrate:rollback` script goes:

```json
"migrate": "php ./vendor/phillipsharring/handlr-backend/scripts/migrate.php up",
```

Existing `down()` methods are harmless; delete them when convenient.

**The container no longer calls `inject()` or `init()`.** Move their parameters into the
constructor.

```bash
rg -n 'function (inject|init)\(' backend/app
```

**Modules.** `handlr-module-ab` before its 0.21-compatible release calls
`invariantError()`, which is gone. Raise it along with the framework.

### Check

**Error responses have one shape.** Every error the framework sends is now:

```json
{ "status": "error", "code": "NOT_FOUND", "message": "Not found." }
```

Before, the `ErrorPipe`, `RequireLoginPipe` and the permission pipes sent
`{"error": "..."}`, and the router's 404 sent `{"message": "404 File Not Found"}`. Look for
code that reads an `error` key from a response body, and for the app's own responses
built by hand:

```bash
# frontend code reading the old key
rg -n '(data|json|body|res|response|result)\??\.error\b' frontend/src frontend/content
# backend responses and tests using the old key
rg -n "'error' =>" backend/app backend/tests
```

Change readers to `message`, and branch on `code` where the reaction differs (see
[Error codes](/backend/api-responses#error-codes)). Hand-built error arrays can become
`$this->presenter->error($message, ErrorCode::...)`.

**403 toasts.** The frontend used to say "Session expired, please try again" for every
403. Now only a CSRF failure does; a policy or permission denial shows its own message.
If the app worked around the old toast, the workaround can go.

**Server-rendered views pick up Tailwind classes** only if the CSS scans them. Add to
`frontend/src/styles/style.css`:

```css
@source "../../../backend/resources/views/**/*.php";
```

**Sessions and seeds.**
- A `SessionInterface` or `SessionHandlerInterface` the app registers is now respected
  instead of overwritten. If the app registers one, make sure it's the one you want.
- Two seed files with the same name (app and a module) now stop `composer run seed`.
  Rename one.

**Optional:** inputs can extend `ValidatedInput` and copy values from `sanitized()`, so
`string|trim` actually trims. See [Validation](/backend/validation).

## 0.20

### Required

**`Query::count()` counts the rows of the query you pass.** A query that starts with
`SELECT COUNT(` now throws. Change those calls to `scalar()`:

```php
// before
$total = $this->count('SELECT COUNT(*) FROM items WHERE list_id = ?', [$id]);
// after
$total = (int) $this->scalar('SELECT COUNT(*) FROM items WHERE list_id = ?', [$id]);
```

```bash
rg -n -A2 -e '->count\(' backend/app
```

**PHP 8.6 needs Pest 5.** In `backend/composer.json`: `pestphp/pest` to `^5.4`, and
`symfony/console` to `^7.4 || ^8.0`.

### Check

- **Route params now beat the request body** in `ValidatedInputFactory`. A handler that
  relied on a body field overriding a route param (it shouldn't) now gets the route's
  value.

## 0.18

### Required

**Component overrides are `hb-file` and `hb-name`.** Rename `<component file="...">` to
`<component hb-file="...">` and `<component name="...">` to `<component hb-name="...">`.
The old form fails the build with an error that says so.

```bash
rg -n '<component[^>]* (file|name)=' frontend
```

### Check

- **404 bakes to `dist/404.html`.** If the host's error page points at `/404/index.html`,
  switch it to `/404.html` (on S3/CloudFront, that's the error document setting).

## 0.17

### Required

- **handlebars `^4.7.10`** in `frontend/package.json` (older releases have a critical
  advisory).

## 0.16

### Check

- **The admin-denied redirect defaults to `/`**, not `/game/`. An app that relied on the
  old default calls `setAdminDeniedRedirect('/game/')`.
- **Table conditions are operator first:** `['>=', 10]`, not `[10, '>=']`.

  ```bash
  rg -n "\[\s*[0-9'\"].*,\s*'(>=|<=|<>|>|<|=|LIKE)'\s*\]" backend/app
  ```

## 0.14

### Check

- **`new SomeRecord($row)` no longer decodes binary UUID columns.** Build records from
  raw query rows with `$table->hydrate($row)` (or a `find*` method), or `$record->user_id`
  comes back as raw bytes.

  ```bash
  rg -n 'new \w+Record\(' backend/app
  ```

## 0.11 to 0.13

Additive: the request-scoped container, lazy pipes, policies, record loading, and route
policy binding arrived here. Nothing to change, but worth adopting: if the app checks
ownership by hand in handlers, a route `->loads(...)->policy(...)` can replace it (see
[Authorization](/backend/authorization)).

## See also

- The CHANGELOG in each package: `handlr-backend`, `handlr-frontend`, `handlr-build`,
  and the app skeleton (`handlr-app`) for changes to the starter files themselves.
- [Installation](./installation): a fresh skeleton is the reference for what an
  up-to-date app looks like. When in doubt, diff a file against it.
