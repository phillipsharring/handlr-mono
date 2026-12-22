# Changelog

## 0.25.1 (unreleased)

### Fixed

- **The seeder builds table classes with the container.** It used `new $table($db)`, so
  a table that asks for more than the database (handlr-module-auth's `UsersTable` takes
  its config) couldn't be seeded. `new Seeder($db, $container)`; `scripts/seed.php`
  passes the app's container.

## 0.25.0

### Added

- **Your own validation rules and sanitizers** (ADR 0007). A service provider declares
  where to find them with `namespaces()`: `['rules' => ['App\\Validation\\Rules\\']]`.
  `not_disposable` in a rules string is then `NotDisposableRule` in any declared
  namespace, built by the container (so it can take services). A name found in two
  namespaces, the framework's included, is an error: you add rules, never replace one.
- **`NamespaceResolver`**, which does that lookup (kind and name in, class name out). The
  registry binds it when providers register.
- **`ValidationResult`**: `isValid()`, `errors()`, `sanitized()`.
- **`RuleValidator::sanitizer()`**: a rule names the sanitizer to run after it passes,
  or `null` (the `BaseRule` default) for none.

### Changed

- **`Validator::validate()` returns a `ValidationResult`** and the `Validator` keeps no
  state. Before, one `Validator` collected the errors and values of every validation it
  ran, so two inputs built in one request saw each other's. `Validator::errors()`,
  `sanitized()` and `isValid()` are gone; inputs using `runValidation()` and
  `$this->sanitized()` need no change.
- **`new Validator(NamespaceResolver, ContainerInterface)`**, both required. Get it from
  the container.
- **A rule with no sanitizer keeps the value an earlier rule cleaned.** In
  `['string|trim', 'in|a,b']`, the value used to come out untrimmed.
- `$this->sanitized()` in a `ValidatedInput` (or `ValidatesRules`) throws when called
  before `runValidation()`, rather than returning null.

### Removed

- **`RuleValidatorFactory` and `SanitizerFactory`.** The `Validator` asks the
  `NamespaceResolver` for the class and the container for the instance. Neither falls
  back to an empty `new Container()` any more.

### Fixed

- **`unique` and `exists` work.** They read `'unique|users,email'` wrongly and threw
  once a value passed (there's no sanitizer for them); they now take the table and then
  the column, quote both, and use the app's `DbInterface` connection rather than a new
  `Db`. The error message no longer repeats the value.
- `min` no longer throws "Sanitizer for min not found" after a value passes.

## 0.24.0

Groundwork for `handlr-module-auth` (ADR 0006, step 1): cookies and the client IP move
into the framework, the testing kit lands, and the last statics around bootstrapping go.

### Added

- **Cookies on `Request` and `Response`.** `Request::cookie($name)` reads one;
  `Response::withCookie(Cookie $cookie)` sets one, and `Response::send()` is now the only
  `setcookie()` call. Build cookies with the injectable **`Cookies`**:
  `$cookies->make($name, $value, expires: ...)`, and `$cookies->forget($name)` to delete.
  Defaults: HttpOnly, SameSite=Lax, path `/`, and Secure everywhere except the `local`
  and `testing` environments (an unknown environment counts as production).
- **Session cookie flags in the framework.** `Session::start()` applies the same flags,
  plus `session.use_only_cookies`, when given a `Cookies`, which the Kernel passes. Apps
  can drop their own `ini_set('session.cookie_*')` setup.
- **`Request::clientIp()`** with **`app.trusted_proxy_hops`** (default 0): with N proxies
  in front of the app, the client is the Nth `X-Forwarded-For` entry from the right, so
  anything a client forges further left is ignored. Replaces each app's `ClientIp::get()`.
- **`RequestFactory`** (injected) builds the `Request` from the superglobals, cookies and
  trusted hops included.
- **`Handlr\Testing\TestCase`**, a base class for app and module tests: a fresh app per
  test from your `createApplication()`, an in-memory **`ArraySession`**, a transaction
  rolled back after each test (`$usesDatabase`), and `request()`, `runPipe()`, `json()`,
  `statusOf()`, `actingAs()`.
- **Nested transactions.** Past the first, `Db::beginTransaction()` / `commit()` /
  `rollBack()` are savepoints, so a handler's transaction runs inside a caller's (or a
  test's). `Db::transactionDepth()`.
- **`BaseMigration::ensureColumn()` and `ensureIndex()`**: add what's missing and return
  whether they did, for migrations that may meet part of the schema already.
- **`Application`**, what an app's `handlrApp()` returns (`container`, `config`,
  `registry`, `root`). The `migrate` and `seed` scripts read `handlrApp()`.
- **`ConfigLoader`**, the instance replacement for `Loader::load()`.
- **`ResolvesFromScope`**: a pipe built in `routes.php` (`new SomePipe('arg')`) that
  needs per-request services; the Router hands it the request scope.
- **`CurrentUser::clear()`** signs the request out.

### Changed (breaking)

- **`Kernel` is built with `new Kernel($container, $router, $appRoot)`.** It was a
  singleton. **`Kernel::getContainer()` is gone**: inject what you need.
  `Kernel::getInstance()` still works, deprecated, but no longer keeps a shared instance.
- **`EnsureCsrfTokenPipe` takes `Cookies`** and sets `XSRF-TOKEN` through the response.
  Its Secure flag now follows the environment; it came from `$_SERVER['HTTPS']`, which is
  empty behind a proxy that terminates TLS, so production sent the cookie without Secure.
- **`CurrentUser::setUserId('')` throws.** An empty id counted as signed in; use `clear()`.
  `LoadCurrentUserPipe` ignores an empty `user_id` in the session.
- **`RequirePermissionPipe` / `RequireAllPermissionsPipe` get `PermissionService` from the
  request scope** (through `ResolvesFromScope`), not from the static container. Used
  outside a route, pass one to the constructor; without one they throw.
- **`.env` is optional.** `ConfigLoader` (and so `Loader::load()`) loads it when it exists,
  and variables already in the environment still win. It used to throw without one.

### Deprecated (removed in 0.25)

- `Request::fromGlobals()` (it trusts no proxies): use `RequestFactory::fromGlobals()`.
- `Loader::load()`: use `(new ConfigLoader())->load()`.
- `Kernel::getInstance()`: use `new Kernel(...)`.
- An app bootstrap's `handlr_app()` returning an array: the scripts still read it, but
  return an `Application` from `handlrApp()`.

### Fixed

- **The `unique` and `exists` validation rules never had a working database.**
  `RuleValidatorFactory` built every rule in a fresh, empty `Container`, and `ExistsRule`
  had a constructor parameter no container could fill. The factory now uses the app's
  container, and both rules take the `Db` by injection.
- **A second `Kernel` in one process got no routes**, because routes were loaded with
  `require_once`. Each Kernel now loads `app/routes.php` itself.

## 0.23.0

### Added

- **`Handlr\Handlers\NoInput`**, the input for a handler that needs none (logout, a
  sweep, a cache flush). `$handler->handle(new NoInput())`.

### Changed (breaking)

- **A handler takes one shape: `HandlerInput`.** `Handler::handle()` is now
  `handle(HandlerInput $input)`; it was `handle(array|HandlerInput $input)`. Calling a
  handler with a raw array is a `TypeError` at the call site, where before it reached
  the handler and a missing key surfaced later as `null`.
- **`EventManager::dispatch()` takes a `HandlerInput`, and it's required.** It was
  `dispatch(string $eventName, array|HandlerInput $input = [])`. An event is a
  `HandlerInput` class that names its fields.
- Existing handlers that declare `array|HandlerInput` still load (PHP lets an
  implementation accept more than its interface), so nothing breaks until something
  passes an array. Narrow them to `HandlerInput` when convenient.
- The `make:handler` and `make:scaffold` stubs generate `handle(HandlerInput $input)`.

### Fixed

- **`BaseMigration::indexExists()` threw on every call.** It bound the table name as a
  query parameter (`SHOW INDEX FROM :t`), which MySQL doesn't allow. It now asks
  `INFORMATION_SCHEMA.STATISTICS`, like `columnExists()`.

## 0.21.0

### Added

- **`ValidatedInput`**, a base class for inputs. It has the constructor every
  `HandlerInput` takes and the `getValidator()` / `getBody()` plumbing `ValidatesRules`
  needs, plus a `sanitized($field)` helper, so an input is just its fields and a
  `validate()` method. Copy values in from `sanitized()` once validation passes and the
  handler gets the cleaned value (`string|trim` actually trims). A missing validator now
  throws a `LogicException` that says so. `ValidatesRules` on its own still works. The
  `make:scaffold` input stub extends `ValidatedInput`.
- **Error codes.** Every error response now carries a machine-readable `code` next to
  its `message`, from the new `Handlr\Api\ErrorCode` enum (`POLICY_DENIED`,
  `CSRF_TOKEN_MISMATCH`, `NOT_FOUND`, ...). `Presenter::error()` and
  `validationError()` take an optional code (an `ErrorCode`, your own string-backed
  enum, or a plain string); left out, it's `ERROR` / `VALIDATION_FAILED`.
  `RequestException` takes an optional `errorCode` and picks one from its status
  otherwise; `PolicyDenied` and `RecordNotFound` set their own.
- **`Handlr\Config\Environment`**: `name()`, `isProduction()`, `isDebug()`, read from
  `app.env` / `app.debug`. Both fail closed: no `app.env` means production, and debug is
  never on in production.
- **`Response::getBody()`.**

### Changed (breaking)

- **One error shape everywhere.** Every error the framework sends is
  `{"status": "error", "code": "...", "message": "..."}`. Before, `ErrorPipe`,
  `RequireLoginPipe` and the permission pipes sent `{"error": "..."}`, and the router's
  404 sent `{"message": "404 File Not Found"}`. **To upgrade:** anything that read
  `error` from a response body reads `message` (and branches on `code`). `ErrorPipe`'s
  constructor now takes `Presenter` and `Environment` too (autowired; only matters if you
  build it by hand).

- **`OutputSanitizer::js()` is now safe, and returns a complete JS literal.** It was
  `addslashes()`, which escapes quotes and backslashes only, so a value containing
  `</script>` could end the script tag (XSS). It's now `json_encode()` with the HTML-safe
  flags (`JSON_HEX_TAG`, `JSON_HEX_AMP`, `JSON_HEX_APOS`, `JSON_HEX_QUOT`): the result
  includes its own quotes and is safe in a `<script>` block or a quoted attribute. It also
  accepts any JSON-encodable value, not only strings. **To upgrade:** drop the quotes you
  wrote around it: `const name = "<?= OutputSanitizer::js($name) ?>";` becomes
  `const name = <?= OutputSanitizer::js($name) ?>;`.

### Changed (breaking)

- **Nothing is called just "Auth" anymore.** Authentication (who is asking) and
  authorization (what they may do) were mixed together in `Handlr\Auth`. They now have
  their own namespaces, and the classes say which one they are. **To upgrade,** replace
  these in your app (a project-wide find and replace, longest names first):

  | Before | After |
  |---|---|
  | `Handlr\Auth\AuthContext` | `Handlr\Authentication\CurrentUser` |
  | `Handlr\Auth\Pipes\SessionAuthPipe` | `Handlr\Authentication\Pipes\LoadCurrentUserPipe` |
  | `Handlr\Auth\Pipes\RequireAuthPipe` | `Handlr\Authentication\Pipes\RequireLoginPipe` |
  | `Handlr\Auth\UnauthorizedException` | `Handlr\Authentication\NotLoggedInException` |
  | `Handlr\Auth\Pipes\StartSessionPipe` | `Handlr\Session\StartSessionPipe` |
  | `Handlr\Auth\AuthorizationService` | `Handlr\Permissions\PermissionService` |
  | `Handlr\Auth\AuthSubject` | removed: use `Handlr\Permissions\UserPermissions` |
  | `Handlr\Auth\AuthorizedUser` | `Handlr\Permissions\UserPermissions` |
  | `Handlr\Auth\PermissionsProviderInterface` | `Handlr\Permissions\PermissionsProviderInterface` |
  | `Handlr\Auth\Pipes\RequirePermissionPipe` | `Handlr\Permissions\Pipes\RequirePermissionPipe` |
  | `Handlr\Auth\Pipes\RequireAllPermissionsPipe` | `Handlr\Permissions\Pipes\RequireAllPermissionsPipe` |

  Then the short names in code (`AuthContext` → `CurrentUser`, and so on down the table).
  `CurrentUser`'s methods are unchanged (`getUserId()`, `isAuthenticated()`).
  `PermissionService::subject()` is now `forCurrentUser()` and `require()` is now
  `requireForCurrentUser()`, both returning `UserPermissions`. The `AuthSubject`
  interface is gone: it had one implementation, and the part you actually replace is
  `PermissionsProviderInterface`, which stays. `Policy::consult()` now names its first
  parameter `$user`; an implementation's own parameter name doesn't have to match.
- **Routes `loads()` a record; nothing about routes says "resolve" anymore.** "Resolve"
  meant two things: the container resolving dependencies, and a route turning `{id}` into
  a record. The container keeps the word. The route side is now plainly loading:

  | Before | After |
  |---|---|
  | `->resolves(ChecklistRecord::class)` | `->loads(ChecklistRecord::class)` |
  | `Handlr\Resolution\...` | `Handlr\RecordLoading\...` |
  | `Resolves` (route spec) | `Loads` |
  | `ResolvePipe` | `LoadRecordPipe` |
  | `Resolver::resolve()` / `TableResolver` | `RecordLoader::load()` / `TableRecordLoader` |
  | `ResolutionRegistry` | `RecordRegistry` (same `for()` method) |

  `RecordNotFound` keeps its name. **To upgrade:** replace `->resolves(` with `->loads(`
  in your routes, and `ResolutionRegistry` with `RecordRegistry` (and its `use` line) in
  your providers' `boot()`.
- **`Invariant` is now `Precondition`** (`Handlr\Invariants\Invariant` →
  `Handlr\Preconditions\Precondition`; `Violation` moved to `Handlr\Preconditions`).
  These check a rule *before* an action ("can this happen right now?"), which is what
  "precondition" means; an invariant is something that's always true of your data.
  **To upgrade:** update the `use` lines and `implements Invariant` in your classes.
- **`Presenter::invariantError()` is now `error()`.** It was always the response for any
  failure that's just a message ("User not found", "Not allowed"), not only a broken rule.
  `validationError()` is unchanged: it also carries a field-by-field error map. **To
  upgrade:** find and replace `invariantError(` with `error(`.
- **`OutputSanitizer` is now `Escape`**, in `Handlr\Views` (was
  `Handlr\Validation\Sanitizers\OutputSanitizer`). It escapes output for a context; it
  never sanitized input. Same methods: `Escape::html()`, `url()`, `js()`, `pdf()`.
  **To upgrade:** find and replace the class name and its `use` line in your views.
- **`EventManager::dispatchNow()` is gone.** It was an alias for `dispatch()`, which already
  runs listeners right away. When queued events arrive, the queued version gets its own
  name. **To upgrade:** replace `dispatchNow(` with `dispatch(`.
- **The container no longer calls `inject()` or `init()`.** Dependencies come in through
  the constructor only. These hooks ran because of their method names, which made them
  easy to miss when reading a class, and nothing used them. **To upgrade:** move any
  `inject()` parameters into the constructor and any `init()` setup into the constructor
  body.
- **`Record::$computed` is now `$readOnly`**, and `computedColumns()` is now
  `readOnlyColumns()`. These are values a query adds, like `COUNT(...) AS item_count`:
  readable on the record, left out of `insert()` and `update()`. Nothing was ever computed
  in PHP, so the old name misled. **To upgrade:** rename `$computed` to `$readOnly` in your
  Records (and any `computedColumns()` call). The old name is ignored, so a Record that
  keeps it would have `update()` write those columns and fail.
- **Migrations only go forward: no `down()`, no rollback.** `MigrationInterface` and
  `BaseMigration` no longer declare `down()`, `MigrationRunner::rollback()` is gone, and
  `migrate.php` accepts only `up`, `fresh` and `help` (the `down`, `rollback` and
  `up step` forms are gone, and so is the batch-count argument). Change a shipped schema
  with a new migration; while developing, edit the migration and run `composer run fresh`.
  **To upgrade:** in your app's `composer.json`, change the `migrate` script from
  `migrate.php up 1` to `migrate.php up` (the extra `1` is now an error), and delete the
  `migrate:rollback` script and anything that calls it. Existing `down()` methods are
  harmless; delete them when convenient. The migration stub no longer generates one.

### Fixed

- **`ErrorPipe` no longer leaks exception details.** An uncaught exception's message,
  class, file and line went to the client in every environment. Now a 500 sends
  `SERVER_ERROR` with "Something bad happened." and the details (plus the trace) appear
  only when `APP_DEBUG=true` **and** `APP_ENV` is set to something other than
  `production`. Make sure production sets `APP_ENV=production` or leaves it unset.
  `Response::withJson()`'s encoding-failure fallback no longer echoes the error either.
- **A view can be rendered more than once in a request.** `View::render()` used
  `require_once`, so a partial rendered in a loop printed only the first time. It also no
  longer needs `HANDLR_APP_ROOT` defined just to create a `View`; the path is worked out
  when it renders.
- **The session store can be replaced.** The Kernel always bound `SessionInterface` over
  `DatabaseSessionDriver`, overwriting anything an app registered. It now uses a
  `SessionHandlerInterface` the app registers (in bootstrap or a provider's `register()`),
  keeps a whole `SessionInterface` the app registers, and falls back to the database
  driver otherwise.
- **Two seed files with the same name now stop `composer run seed`.** Before, a provider's
  `010_widgets.php` silently replaced the app's file of the same name, so one of them never
  ran. The seeder now names both files and stops before seeding anything.
- **Two seed files that seed the same table both keep their rows.** The seed data was
  combined with `array_merge()`, keyed by Table class, so a second file seeding
  `UsersTable` replaced the first file's rows instead of adding to them. Both sets of rows
  are now inserted, in file order. (New `Handlr\Database\Migrations\SeedFiles` does the
  finding and loading.)
- **`make:record` no longer suggests public properties for columns.** The stub's comments
  said to declare `public string $name;`, but a real property hides the column value
  stored in `$data`: reading it throws "must not be accessed before initialization", and a
  value set on it never reaches `update()`. The stub now documents columns with
  `@property` lines, as the Database docs always said.
- **`make:scaffold`'s input shows the real rule syntax.** Its sample rule was
  `'required|string|max:120'`, a single string, which `Validator::validate()` rejects with a
  `TypeError`. It's now `['required', 'string|trim,max:120']`: one array per field, with `|`
  only between a rule and its arguments.

## 0.20.2

Lockstep bump. No functional changes to `phillipsharring/handlr-backend` this release.

## 0.20.1

### Fixed

- **The makers run on Symfony Console 8.** `GeneratorRunner` called `Application::add()`,
  which Console 8 removed, so every `composer run make:*` failed with "Call to undefined
  method". It now uses `addCommand()`, like the migrate, seed and module scripts already did.
- **Symfony ranges are `^7.4 || ^8.0`.** `addCommand()` arrived in Console 7.4, so the old
  `^7.0` floor allowed versions the scripts can't run on.

## 0.20.0

### Changed (breaking)

- **`Query::count()` now counts the rows of the query you pass**, by wrapping it:
  `SELECT COUNT(*) FROM (<your query>) AS counted`. Before, it ran a `COUNT(*)` query you
  wrote. Pass the query you'd use to fetch the rows, so one base query can feed `rows()`,
  `count()` and `exists()` and the three always agree. A query starting with
  `SELECT COUNT(` now throws (it would count its own single row and return 1). **To
  upgrade:** change `$this->count($sql, ...)` on a `COUNT(*)` query to
  `(int) $this->scalar($sql, ...)`, which works before and after this release; do this
  for a `WITH ... SELECT COUNT(*)` query too, since the check only sees the start of the
  query.

### Added

- **`Query::exists()`**: whether a query returns at least one row, by wrapping it in
  `SELECT EXISTS(...)`. Use a dedicated check (`SELECT 1 FROM ... WHERE ...`) or the same
  base query you pass to `rows()` and `count()`.

### Security

- **Route params now win over the request body** in `ValidatedInputFactory::makeValidatedInput()`.
  Precedence is body, then route params, then `$additionalData` (highest). Before, a body
  field could replace a route param of the same name, so `PATCH /things/{mine}` with
  `{"id": "{yours}"}` could act on a record the route's policy never authorized. Apps that
  pinned the route id through `$additionalData` keep working unchanged.

### Fixed

- **PHP 8.6: no more session warnings in responses.** `DatabaseSessionDriver` now
  implements `SessionIdInterface` and `SessionUpdateTimestampHandlerInterface`
  (`create_sid()`, `validateId()`, `updateTimestamp()`). Without them PHP 8.6 warns on
  every request, and the dev server prints the warning into the response ahead of the JSON.
- **`make:scaffold` generates code that runs.** The pipe had the wrong `Request`/`Response`
  imports, no constructor, and a stale `WidgetInput` reference; the test had a syntax error.
  Now the pipe injects its handler, the input factory and the presenter; the input uses
  `ValidatesRules`; and the test is a Pest test in `tests/Unit/<name>/`.
- **`make:migration CreateWidgetsTable` names the table** (`widgets`) and starts it with
  `id`, `created_at` and `updated_at`. Other names get a `your_table` placeholder.
- **Symfony 8 is allowed** (`symfony/console`, `filesystem`, `process` `^7.0 || ^8.0`), so
  apps can use Pest 5, which PHP 8.6 needs.
- **The Kernel no longer overwrites a `ChangeRecorder` or `SessionTransport` you registered.**
  The app's bootstrap and every provider's `register()` run before the Kernel initializes,
  and the Kernel then bound its defaults (`NullRecorder`, `CookieTransport`) unconditionally,
  silently replacing an audit/undo module's recorder or an app's `HeaderTransport`. Each
  default is now bound only when nothing is registered yet.

## 0.19.0

Lockstep bump. No functional changes to `phillipsharring/handlr-backend` this release.

## 0.18.0

Lockstep bump. No functional changes to `phillipsharring/handlr-backend` this release.

## 0.16.0

### Added

- **`RequestTrace`** — per-request identity bound as a singleton on the root
  container and reset at the top of every `Router::dispatch()`: a correlation `id`
  (UUIDv7, time-sortable), `method`, `path`, an optional `actor`, and `elapsedMs()`.
  Root pipes inject it once and read live fields; scoped handlers resolve it upward.
  `LogPipe` now stamps the id on every log line (`{id} {method} {uri}`), and every
  dispatched response (including 404s) carries an `X-Request-Id` header. Purely
  additive; the seam other request-scoped features (undo capture, auditing) will
  build on.
- **Change-capture seam (`ChangeRecorder`).** `Table::insert/insertMany/update/delete`
  now report each write as a `Change` (op, table, id, before, after) to a container-bound
  `ChangeRecorder` — but only when its `isRecording()` gate is true, so an app that isn't
  capturing pays one boolean check and no before-image reads. The Kernel binds a no-op
  `NullRecorder` by default; a module (undo, audit) rebinds it in its provider and arms it
  per request. `update`/`delete` capture the before-image via one extra `findById` *only*
  while recording. Also adds **`Table::cascades()`** (default `[]`) to declare
  `ON DELETE CASCADE` children so a consumer can snapshot them before a hard delete.
  `Table::__construct` gains an optional `ChangeRecorder` param (defaults to `NullRecorder`)
  — non-breaking for direct construction; container-resolved tables receive the bound one.
- **`Response::getStatusCode()` / `getHeader()` / `getHeaders()`** — read accessors
  to match the existing `withStatus()` / `withHeader()` setters (the response was
  write-only before; `getStatusCode()` was even referenced in a doc example).

### Changed

- **Table conditions are operator-first only.** `['>=', 10]` is accepted; the
  previously-tolerated swapped form `[10, '>=']` is not — it existed only to paper over
  argument order, which runs against "one shape in, and it fails loud" (see the Principles
  page). Use the explicit named form when you want to be unambiguous:
  `['operator' => '>=', 'value' => 10]`. (`buildOrderBy` was already strict this way.)
  **BREAKING** only if you relied on the swapped order.

## 0.15.1

### Added

- **`Response::HTTP_CONFLICT` (409)** — added the missing 409 status constant.

## 0.15.0

### Added

- **Group-level `resolves()` / `policy()`** — call them on a route group *before*
  adding any route to set a default that every route in the group (and nested
  groups) inherits, unless a route overrides with its own `->resolves()->policy()`.
  The per-route fluent form is unchanged; the disambiguation is purely "has this
  group added a route yet." Lets an object-scoped route tree declare its
  resolve/policy once instead of repeating it on every route.

## 0.14.0

### Changed

- **UUID binary↔string conversion is centralized in `Table`.** `Record` is now a
  plain data holder: its constructor stores data verbatim and no longer decodes
  `$uuidColumns`, which duplicated what `Table` already does (the encode/write
  path was Table-only). All `Table` fetches decode via the shared `hydrateRow()`
  path — including `findById()`, which previously hand-rolled hydration and
  decoded only the primary key.
  - New: **`Table::hydrate(array $row): Record`** — the sanctioned way to build a
    record from a raw custom-query row (decodes pk + `$uuidColumns`).
  - **BREAKING:** `new SomeRecord($rawDatabaseRow)` no longer decodes binary UUID
    columns; route raw rows through `Table::hydrate()` (or a `find*`), otherwise
    `$record->user_id` returns the raw `BINARY(16)` value.

  Note: this was a layering cleanup, not a bug fix — the old `Record`-ctor decode
  plus an idempotent `binToUuid` meant records already exposed string UUID columns.

## 0.13.1

### Added

- **Fluent route policy binding** — `->resolves(RecordClass)` and `->policy(Action)`
  chain off a route declaration as an alternative to the `new Resolves(...)` spec
  arg. They attach metadata to the most recently registered route and return the
  group/router, so route chaining continues:

  ```php
  $router->delete('/checklists/{id:uuid}', [DeleteChecklist::class])
      ->resolves(ChecklistRecord::class)
      ->policy(ChecklistAction::Delete);
  ```

  `policy()` must follow `resolves()`. The spec-arg form still works.

## 0.12.0

### Added

- **Route policy binding** — a route can declare `new Resolves(RecordClass, Action)`
  as trailing metadata (`->delete('/checklists/{id:uuid}', [Handler::class],
  new Resolves(ChecklistRecord::class, ChecklistAction::Delete))`). `Router::dispatch()`
  injects a generic `ResolvePipe` just before the handler (after auth pipes) that
  resolves the record via its Table, consults its Policy with the action, and binds
  it into the request scope for the handler to receive by type hint.
- **`ResolutionRegistry`** — maps `RecordClass → [Table, Policy]` (populated in a
  provider's `boot()`), so routes name only the record + action. Registered as a
  singleton by the Kernel, along with a default `Resolver` (`TableResolver`).

### Changed

- `RecordNotFound` and `PolicyDenied` now extend `RequestException`, so the global
  `ErrorPipe` renders them as 404 / 403 wherever a record is resolved or a policy
  consulted (including `Decision::orDeny()` inside a handler). `RequestException` is
  no longer `final`.

## 0.11.0

### Added

- **Request-scoped container** — `Container::scope()` returns a child that reads
  through to its parent but keeps writes local, discarded at end of request. Lets
  a pipe bind a request-lifetime instance (e.g. a resolved Record) that downstream
  handlers receive by type hint, without leaking into app-level bindings or across
  requests.
- **Lazy pipe resolution** — `Pipeline::defer()` resolves a route pipe only when
  the chain reaches it. `Router::dispatch()` now opens a per-request scope and
  defers route pipes through it, so a short-circuiting pipe (auth/policy denial)
  means downstream handlers are never constructed.
- **Resolution layer** — `Resolver` / `TableResolver` (findById-or-throw) and
  `RecordNotFound`, for turning a route `{id}` into its record.
- **Invariants layer** — `Invariant` interface + `Violation`, one class per rule.
- **Policies layer** — `Policy` interface (object-level authorization),
  `PolicyAction` marker, `Decision` (`grant`/`deny`/`orDeny`), and `PolicyDenied`.
- `Table` is now annotated `@template T of Record`, so `findById()` and a
  `Table<T>`-typed `Resolver::resolve()` carry the concrete record type.

## 0.1.0

Initial release. Nothing changed, except everything.
