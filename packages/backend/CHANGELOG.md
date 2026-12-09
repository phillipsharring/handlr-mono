# Changelog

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
