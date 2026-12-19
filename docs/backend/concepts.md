# Core Concepts

Two ideas carry most of Handlr. A **pipeline** (you may know it as *middleware*) runs a
request through a series of steps, and each step can pass the request on or answer it
itself. A **handler** (as in the *command handler* pattern) does one piece of work and
knows nothing about where the request came from.

Every web app needs both: the steps every request goes through (sessions, CSRF, logins)
and the actual work. Handlr keeps them apart, so the same work can run from a web
request, an event or a test.

One request flows through a small, readable set of pieces:

<div class="flow">
  <div class="flow-step">Kernel</div>
  <div class="flow-step"><code>Router::dispatch()</code></div>
  <div class="flow-step">Request-scoped Container</div>
  <div class="flow-step">Pipeline of Pipes</div>
  <div class="flow-step flow-end">Handler</div>
</div>

Everything below the pipe layer is HTTP-agnostic: the same **Handler** serves an
HTTP request and an event dispatch. The two ideas that make the whole thing tick —
**laziness** and **scope binding** — are covered at the end.

## Pipe

A **Pipe** is onion middleware. It sees the HTTP `Request`/`Response` and either
passes control on or short-circuits.

```php
interface Pipe
{
    public function handle(
        Request $request,
        Response $response,
        array $args,
        callable $next,
    ): Response;
}
```

- Call `$next($request, $response, $args)` to continue to the next pipe.
- Return a `Response` **without** calling `$next` to short-circuit (not logged in,
  validation failed, cache hit) — nothing downstream runs.

Pipes are where HTTP concerns live: CORS, session, CSRF, login, permissions, validation,
resolution. The `Pipeline` folds a route's pipe list into a nested chain of
closures and runs it (`src/Core/Routes/Pipeline.php`).

## Handler

A **Handler** is one unit of business logic. It has no HTTP awareness: no
`Request`, no `Response`, no session, no cookies. The pipe reads those into the input
and writes the result back out to them.

```php
interface Handler
{
    public function handle(HandlerInput $input): ?HandlerResult;
}
```

The same handler runs whether the input came from an HTTP pipe or an
[event dispatch](./events). That symmetry is the point: business logic is written
once and reused.

It always takes the same shape: a `HandlerInput`. A pipe builds one from the request, an
event is one, and a handler that needs nothing gets `new NoInput()`. A raw array is a
`TypeError`, so a missing input class shows up where you call the handler, not as a
`null` field later.

> [!TIP] Handlr the framework, Handler the class
> The framework's name drops the "e", Flickr-era style. The code doesn't: it's
> `Handler`, `HandlerInput` and `HandlerResult`, plain English, because a class name
> should say what the thing is. No vowel went missing by accident, and there's no
> `HandlrResult` to look for.

## HandlerInput

A **HandlerInput** is a typed input object — the validated, sanitized shape a
handler expects, built from the raw request body (plus route params and any
server-set fields).

```php
interface HandlerInput
{
    public function __construct(
        array $body = [],
        ?Validator $validator = null,
    );
}
```

You rarely implement it directly: extend `ValidatedInput`, which has this constructor
already, and write only your fields and a `validate()` method (see
[Validation](./validation#in-a-handlerinput)).

A pipe usually builds one with `ValidatedInputFactory` (which merges route params +
parsed JSON body + server extras like a `user_id`, runs the [Validator](./validation),
and hands back `[$input, $errors]`). If `$errors` is non-empty the pipe returns a
`422` and the handler never runs; otherwise it calls `$handler->handle($input)`.

When the same field arrives more than once, server extras win, then route params,
then the body. Route params beat the body because a route policy authorizes the id
in the URL: `PATCH /checklists/{id}` with a different `id` in the body still acts on
the checklist in the URL.

## HandlerResult

A **HandlerResult** is the structured outcome of a handler — never static, always an
injected instance:

```php
// success
$this->result->ok($data, $meta);

// failure
$this->result->fail($errors, $meta);
```

It carries `success`, `data`, `errors`, `meta`. The calling pipe maps it to a
`Response` (usually via the [Presenter](./api-responses) envelope). Keeping the
result a value — not a thrown exception or an echoed string — is what lets the same
handler feed both HTTP and events.

## Listener

A **Listener** is just a Handler registered on an event name. Same interface; it
typically returns `null`. This is why business logic composes cleanly across HTTP
and events — see [Events & Listeners](./events).

## The request lifecycle

1. **Kernel boot** (`src/Core/Kernel.php`) — registers core services (Logger, Db,
   Session, Mailer, the `RecordRegistry` + `RecordLoader`), adds the global pipes
   (`ErrorPipe`, `LogPipe`), then runs the provider lifecycle: `boot()` all
   providers → load `app/routes.php` (which *declares* junctions) → apply provider
   routes (which *fill* them). Order matters — junctions must exist before providers
   attach to them.
2. **Dispatch** (`Router::dispatch()`) — match the route, extract params, open a
   per-request container scope, build the pipeline, run the onion, return the
   `Response`.
3. **Teardown** — the request scope is discarded when dispatch returns; nothing
   leaks into app-level bindings or the next request.

## The container scope

`Router::dispatch()` opens a **request-lifetime child container** with
`$container->scope()`. Shared services (Db, Logger, tables) resolve from the parent;
anything a pipe binds locally is visible only for this request and thrown away after.

This child is how a pipe hands data to a handler by type. When a pipe calls
`$scope->singleton(ChecklistRecord::class, $record)`, a handler whose constructor
type-hints `ChecklistRecord` receives that exact instance — because the child scope
autowires *through itself*. The [LoadRecordPipe](./authorization) uses this to deliver
a loaded, authorized record to the handler. See the [Container](./container) page
for the mechanics.

## Laziness

Route pipes and the handler are **deferred** — `Pipeline::defer(fn => $scope->get($pipe))`
resolves a pipe only when the chain reaches it. So if a login, CSRF or policy pipe
short-circuits, the downstream pipes and the handler are **never constructed**. This
isn't just an optimization: it's what makes "an unauthorized request cannot build
the handler" a structural guarantee rather than a convention.

## Explicit, not magic

Constructor injection everywhere, no static global state, no facades. Each
abstraction is a small interface you can read top to bottom. When you need to know
what a route does, you follow its pipe list; when you need to know what a pipe
needs, you read its constructor. Nothing resolves out of a hidden global.

## See also

- [Routing & Junctions](./routing) — building the pipe stacks.
- [Container](./container) — DI and the request scope in depth.
- [Authorization](./authorization) — load → consult → bind.
- [Validation](./validation) — building typed, validated input.
