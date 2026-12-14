# Routing & Junctions

Routes map an HTTP method + path to a **stack of pipes** ending in a handler. You
build them with a fluent `Router` / `RouteGroup` API, and you compose cross-cutting
pipe stacks once as **junctions** that service providers attach to.

## Verbs

```php
$router->get('/health', [HealthCheckPipe::class]);
$router->post('/users', [CreateUserPipe::class]);
$router->patch('/users/{id:uuid}', [CheckBlockedPipe::class, UpdateUserPipe::class]);
$router->delete('/users/{id:uuid}', [DeleteUserPipe::class]);
```

The array is the **pipe stack** for that route: the pipes it runs, in order (see
[Core Concepts](./concepts)). Every entry is a pipe; a handler never goes in this list.
The last pipe is usually the one that does the route's actual work: it builds the input,
calls its handler, and turns the result into the response. In [Your First App](/getting-started/first-app),
that's `ListWidgetsPipe`. Any pipes before it run first, for checks like
`CheckBlockedPipe` (is this user blocked?), and any of them can stop the request early.

## Path parameters

Parameters are `{name}` or `{name:type}`:

| Pattern | Matches | Compiles to |
|---|---|---|
| `{id}` | any non-slash segment | `[^/]+` |
| `{id:int}` | integers — `123` | `\d+` |
| `{id:uuid}` | UUIDs — `550e8400-…` | `[0-9a-f-]{36}` |
| `{slug:slug}` | slugs — `my-post` | `[a-z0-9-]+` |
| `{path:[a-z/]+}` | a custom regex | your regex, verbatim |

Typed params are self-documenting **and** disambiguating: a literal `/search` can
never match `/{id:uuid}`, so the two don't shadow each other. Extracted values
arrive in the pipe's `$args` (and on `$request->getRouteParams()`). Registering the
same `METHOD path` twice throws — with the offending provider named (see
[Service Providers](./service-providers)).

## Groups

`group()` shares a prefix and pipe stack across routes; call `end()` to pop back
out. Groups nest, and **a parameter can live in the group prefix** — so object-scoped
route trees don't repeat the id:

```php
$router->group('/checklists')
    // GET /checklists
    ->get('', [ListChecklists::class])
    // POST /checklists
    ->post('', [CreateChecklist::class])
    ->group('/{id:uuid}')
        // GET /checklists/{id}
        ->get('', [GetOne::class])
        // PATCH /checklists/{id}
        ->patch('', [Update::class])
        // DELETE /checklists/{id}
        ->delete('', [Delete::class])
        ->group('/items')
            // PATCH /checklists/{id}/items
            ->patch('', [UpdateItems::class])
            // PATCH /checklists/{id}/items/sort
            ->patch('/sort', [SortItems::class])
        ->end()
    ->end()
->end();
```

Pipes are **inherited and merged** — a nested group's routes run the outer pipes
then the inner ones. `through([...pipes])` is a group with no prefix change: a way
to layer pipes on a run of routes without altering their paths.

> [!IMPORTANT]
> Always `end()` a nested group. Without it, subsequent routes attach to the
> nested group instead of its parent.

## Junctions

Real apps declare a few cross-cutting pipe stacks (CORS, session, CSRF, auth) once,
then let each domain's service provider attach its own routes. A **junction** is a
named extension point on a group:

```php
// app/routes.php — declare the junctions once
$router->group('/api', [CorsPipe::class, VerifyOriginPipe::class])
    // /api, no session/auth
    ->junction('api.basic')
    ->through([StartSessionPipe::class])
        // + session, no auth
        ->junction('api.public')
    ->end()
    ->through([StartSessionPipe::class, SessionAuthPipe::class, EnsureCsrfTokenPipe::class])
        ->junction('api.session')
        ->through([VerifyCsrfTokenPipe::class, RequireAuthPipe::class])
            // logged-in
            ->junction('api.authed')
            ->group('/admin', [new RequirePermissionPipe('admin.access')])
                // admin-only
                ->junction('api.admin')
            ->end()
        ->end()
    ->end()
->end();
```

```php
// app/SomeServiceProvider.php — fill a junction from anywhere
public function routes(Router $router): void
{
    $router->intoJunction('api.authed')
        ->group('/things')
            ->get('', [ListThings::class])
            ->post('', [CreateThing::class])
        ->end();
}
```

`intoJunction('name')` returns the group declared under that name, with its full
prefix and pipe stack — so anything attached inherits them. This is the seam that
lets a module ship routes without redeclaring your session/CSRF/auth stack.
Declaring a junction name twice, or looking up an unknown one, throws with the list
of available names. See [Service Providers](./service-providers) for load order.

## Global pipes

`$router->addGlobalPipe($pipe)` runs a pipe on **every** route, outermost first —
this is where the Kernel wires `ErrorPipe` (renders any thrown `RequestException`
at its status) and `LogPipe`.

## Resolve & authorize a route's object

Object-scoped routes can declare the record they operate on and the policy that
guards it. The framework then resolves the record, consults the policy, and binds
the record for the handler — before the handler runs. Full model in
[Authorization](./authorization).

### Per route

```php
$router->intoJunction('api.authed')
    ->patch('/checklists/{id:uuid}', [UpdateChecklist::class])
        // load by {id}, bind for the handler
        ->resolves(ChecklistRecord::class)
        // consult ChecklistPolicy with Edit → 403 on deny
        ->policy(ChecklistAction::Edit);
```

`resolves(RecordClass, $param = 'id')` loads the record whose id is in the route param
(`id` unless you name another) and hands it to the handler. On its own, that's all it
does: no permission check.

`policy(Action)` adds the check. It asks the record's policy whether this user may do
this action to *this* record, and answers `403` if not. A policy always decides about a
specific record, so on a route it needs `resolves()` to load one first: `policy()` with
no `resolves()` before it throws when the routes load ("there is no record to
authorize").

That's only true of the route shortcut. A handler can also call a policy itself, on a
record it loaded some other way (see [Authorization](./authorization)).

### Group-level defaults

Call `resolves()`/`policy()` on a **group, before adding any route**, to set a
default that every route in the group (and nested groups) inherits — unless a route
overrides it:

```php
->group('/checklists/{id:uuid}')
    // group default
    ->resolves(ChecklistRecord::class)->policy(ChecklistAction::View)
    // inherits View
    ->get('', [GetOne::class])
    // inherits View
    ->post('/reuse', [Reuse::class])
    ->patch('', [Update::class])
        // this route only: Edit instead of the group's View
        ->policy(ChecklistAction::Edit)
    ->group('/items')
        // subgroup default (record still inherited)
        ->policy(ChecklistAction::Edit)
        ->patch('', [UpdateItems::class])
        ->patch('/{item_id:uuid}/toggle', [Toggle::class])
            // this route only: Check instead of the subgroup's Edit
            ->policy(ChecklistAction::Check)
    ->end()
->end();
```

Route by route, here's the policy action each one checks:

| Route | Action | Where it comes from |
|---|---|---|
| `GET /checklists/{id}` | View | the group default |
| `POST /checklists/{id}/reuse` | View | the group default |
| `PATCH /checklists/{id}` | Edit | its own `->policy()`, replacing the group's View |
| `PATCH /checklists/{id}/items` | Edit | the `/items` subgroup's default |
| `PATCH /checklists/{id}/items/{item_id}/toggle` | Check | its own `->policy()`, replacing the subgroup's Edit |

Two things to notice. The `/items` subgroup sets a policy but no `resolves()`, so it keeps
the outer group's record: every route under it still loads the **checklist** from `{id}`,
not the item. And both overrides here change only the action, not the record (a route
can call its own `->resolves()` to load a different one). The toggle route asks "may this user *Check* items on this checklist?" instead of "may they *Edit*
it?", so a user who can tick items off but can't edit the list (on a shared list, say)
can still use it.

The disambiguation is simple: `->group(...)` returns a fresh group with no routes
yet, so `resolves()`/`policy()` on it set the **group default**; once a route has
been added, they attach to **that route**. Register the group default *before* the
group's routes. `policy()` as a group default with no prior `resolves()` throws.

## How dispatch runs a route

Take `PATCH /api/checklists/{id}`, declared on the `api.authed` junction with
`->resolves(ChecklistRecord::class)->policy(ChecklistAction::Edit)`. Here's what
`Router::dispatch()` does with one request to it, top to bottom:

<div class="flow">
  <div class="flow-step">Match the route<small>no route matches: 404, and nothing below runs</small></div>
  <div class="flow-step">Open a request scope<small>a <a href="./concepts#the-container-scope">container</a> that lives for this one request</small></div>
  <div class="flow-step">Global pipes<small><code>ErrorPipe</code>, <code>LogPipe</code>: on every request</small></div>
  <div class="flow-step">The junction's pipes<small><code>CorsPipe</code>, <code>VerifyOriginPipe</code>, the session pipes, <code>RequireAuthPipe</code> (401 if logged out)</small></div>
  <div class="flow-step flow-optional"><code>ResolvePipe</code><small>only on routes with <code>resolves()</code>: loads the checklist (404 if missing), asks its policy about Edit (403 if denied)</small></div>
  <div class="flow-step flow-end">The route's last pipe<small>builds the input, calls the handler, returns the response</small></div>
</div>

Each pipe can answer on its own and stop there: `RequireAuthPipe` returns the 401
itself, and the boxes below it never run. They're never even **built**. The router
creates each route pipe from the request scope only when the request reaches it, so a
logged-out request never constructs `ResolvePipe`, the last pipe, or the handler and
the tables it asks for.

`ResolvePipe` isn't in your route's pipe list. The router adds it, just before the
route's last pipe, when the route declares `resolves()`. That spot puts it after the
auth pipes, so it knows who the user is, and before the handler, so the handler
receives a checklist that's already loaded and allowed.

## See also

- [Core Concepts](./concepts) — pipes, the onion, lazy resolution, the container scope.
- [Authorization](./authorization) — resolution, policies, invariants.
- [Service Providers](./service-providers) — where routes, events, and bindings register.
