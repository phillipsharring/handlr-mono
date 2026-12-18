# The Container & Request Scope

A **dependency injection container** builds your objects for you. A class lists what it
needs in its constructor; the container creates those things (and whatever *they* need)
and passes them in.

You'll need one as soon as a handler needs a table that needs a database connection.
Without a container, every one of those `new` calls is yours to write, in the right
order, everywhere. You talk to the container directly only to tell it what it can't
work out alone, like which class to use for an interface.

Handlr's container is a small autowiring DI container. It has the usual
registration methods, reflection-based constructor injection, and one feature that
the rest of the framework leans on hard: **request scopes**.

## Registration

```php
// interface → concrete
$container->bind(LoggerInterface::class, Logger::class);

// shared instance
$container->singleton(Db::class, $db);

// new every resolution
$container->factory(Report::class, fn() => new Report());

// second name
$container->alias('log', LoggerInterface::class);

$logger = $container->get(LoggerInterface::class);
```

`bind()` dispatches by argument type: a callable becomes a `factory`, an object
becomes a `singleton`, a class-string sets an interface→concrete map. Both classes
in a bind are checked to exist.

## Autowiring

`get()` resolves a class by reflecting its constructor and resolving each typed
parameter from the container, recursively. Rules:

- **Class-typed** params resolve from the container.
- **Builtin or untyped** params must have a default (otherwise a `ContainerException`).
- **Union-typed** params must have a default.
- A **circular dependency** guard throws rather than looping.
- Resolving `Container::class` / `ContainerInterface::class` returns the container itself.

Dependencies come in through the constructor, and only there. There's no setter
injection and no `init()` hook that runs because of its name: if a class needs setup,
it does it in its constructor, where anyone reading the class will look first.

## `has()` is deliberately strict

`has($abstract)` is true **only for explicit registrations** (a bind, singleton,
factory, or alias) — it reads through to a parent container but returns `false` for
a class that merely *could* be autowired. This strictness is what makes scopes work.

## Request scopes

`$container->scope()` returns a child container whose `$parent` is the current one.
The Kernel-level container holds your app's shared services; a scope is a throwaway
overlay for a single request.

```php
$scope = $container->scope();
// request-only binding
$scope->singleton(ChecklistRecord::class, $record);

// receives $record by type hint
$handler = $scope->get(DeleteChecklist::class);
```

The resolution rule inside a scope:

> If the class is **not** registered locally and the **parent has it**, delegate to
> the parent (shared services stay shared, single-instance). Otherwise the **child
> builds it itself** — so its dependencies resolve *through the child* and can pick
> up anything bound locally in the scope.

That second clause is the whole trick. A handler isn't registered anywhere, so the
scope builds it locally; building it locally means its `ChecklistRecord` constructor
param resolves against the scope, where a pipe bound the resolved record. A shared
service like `Db` *is* on the parent, so it resolves once, up there, and every scope
shares it.

```php
// A pipe hands a value to everything downstream, by type:
final class BindCurrentTeam implements Pipe
{
    public function __construct(
        private ContainerInterface $container,
        private TeamsTable $teams,
    ) {}

    public function handle(
        Request $req,
        Response $res,
        array $args,
        callable $next,
    ): Response {
        $team = $this->teams->findById($args['team_id']);
        // (dispatch already opened one)
        $this->container->scope();
        // ...bind into the active request scope...
        return $next($req, $res, $args);
    }
}
```

In practice you rarely write scope plumbing yourself — the
[`LoadRecordPipe`](./authorization) does exactly this to deliver a resolved, authorized
record to a handler. But the mechanism is general: any pipe can bind a
request-lifetime instance, and any downstream constructor can receive it by type
hint, with no service-locator lookup and no leakage across requests.

## Why scopes instead of a request bag

The alternative — stuffing values into a `$request` attributes bag and pulling them
out by string key in the handler — is stringly-typed and easy to forget. Scope
binding keeps it **typed**: the handler declares `ChecklistRecord $checklist` in its
constructor, and either the framework provides it or construction fails loudly. It
also composes with laziness — because the handler is `defer()`'d, a pipe that
short-circuits (a login or policy denial) means the handler, and its demand for the bound
record, never materialize.

## See also

- [Core Concepts](./concepts) — the lifecycle and lazy pipe resolution.
- [Authorization](./authorization) — the `LoadRecordPipe` that binds records into the scope.
