# Authorization

**Authorization** answers: *what may the current user do?* (Who the current user is, is
[Authentication](./authentication).) Handlr has two tools for it:

- **Permissions** are coarse: may this user use the admin area at all? They're pipes on
  a route group, checked against the user's roles and permissions.
- **Policies** are per record: may this user edit *this* checklist? The route loads the
  record and asks its policy before the handler runs.

You need authorization the moment two people use the same app: without it, anyone who
can log in can reach everyone's data.

A rule that doesn't depend on who's asking ("a checklist holds 100 items") isn't
authorization at all. That's a [precondition](./preconditions).

## Permissions: may this user do this kind of thing?

Add a permission pipe to a route or a group:

- **`RequirePermissionPipe(string|array $permissions)`** passes if the user has **any**
  of the listed permissions.
- **`RequireAllPermissionsPipe(...)`** requires **all** of them.

Nobody logged in gets a `401`; logged in without the permission gets a `403`. Put them
after `LoadCurrentUserPipe` (see [Authentication](./authentication)).

```php
->group('/admin', [new RequirePermissionPipe('admin.access')])
    ->junction('api.admin')
->end()
```

### Connecting your roles and permissions

The framework doesn't own your roles and permissions tables; your app connects them:

- **`PermissionsProviderInterface`**: implement `getRolesForUser(string $userId): array`
  and `getPermissionsForUser(string $userId): array` over your own tables.
- **`PermissionService`**: `forCurrentUser(): ?UserPermissions` loads (and caches) the
  current user's roles and permissions, or returns `null` when nobody is logged in;
  `requireForCurrentUser(): UserPermissions` throws `NotLoggedInException` instead.
- **`UserPermissions`** (`id()`, `hasRole($role)`, `hasPermission($permission)`): what
  `PermissionService` hands back.

```php
$this->permissions->forCurrentUser()?->hasPermission('admin.access');
```

`PermissionsProviderInterface` is an interface because it's the part you replace: it
reads *your* tables. `UserPermissions` isn't: nothing needs a second kind.

Register your `PermissionsProviderInterface` in a service provider's `register()`, and
the permission pipes use it. The skeleton already does, for its `roles` and
`permissions` tables.

## Policies: may this user do this to this record?

Most Handlr apps are **multi-user**: many users' rows sit side by side in the same
tables, each one owned through a `user_id` column. The database doesn't keep one
user's rows away from another's; a check in your code does. If that check is
something each handler must *remember* to run, it eventually gets forgotten, and a
forgotten ownership check is an IDOR bug. IDOR (*insecure direct object reference*) is the bug where
changing the id in a URL, `/checklists/41` to `/checklists/42`, gets you somebody
else's checklist, because the code loaded the row by its id and never asked whether
it was yours.

This layer moves the check out of the handler and onto the route. The route declares
what it operates on and who may do it; the framework loads the record,
authorizes it, and hands it to the handler already loaded and already checked. The
handler literally cannot act on an object it didn't receive.

> [!WARNING] Only on routes that declare it
> The protection exists on a route only when that route uses `loads()` and
> `policy()`. A handler that reads the `{id}` route param and calls `findById()`
> itself still works, and that route has no ownership check at all. Any route with a
> record id in it should declare both.

Three steps get the record to the handler: a **loader** loads it, the **policy**
decides, and the record is **bound** into the request for the handler to receive.

### Loading: find the record once

A policy needs the *loaded* object ("may B edit **this** checklist"). Loading
turns a route `{id}` into its record.

```php
namespace Handlr\RecordLoading;

interface RecordLoader
{
    /**
     * @template T of Record
     * @param  Table<T>   $table
     * @return T
     * @throws RecordNotFound   (maps to 404 via the ErrorPipe)
     */
    public function load(Table $table, int|string $id): Record;
}
```

The default `TableRecordLoader` is a thin `findById()`-or-throw. `RecordNotFound`
extends `RequestException` (status 404), so the global `ErrorPipe` renders it with
no extra wiring. Loading is a pure lookup: no permission check, no state filtering.

### The policy

A policy answers a subject × action × object question. **One policy class per
resource type**, action-dispatched — because the actions over one resource share
context (ownership, collaborator roles), so they belong together.

```php
namespace Handlr\Policies;

/** @template TResource of object */
interface Policy
{
    /** @param TResource $resource */
    public function consult(
        CurrentUser $user,
        PolicyAction $action,
        object $resource,
    ): Decision;
}
```

- **`PolicyAction`** is a marker interface implemented by a per-domain enum, so
  actions are typed at the call site (`ChecklistAction::Edit`) — not stringly-typed.
- **`Decision`** is a value object: `Decision::grant()` / `Decision::deny($reason)`,
  with `denied(): bool` and `orDeny(int $status = 403): void`.
- **`PolicyDenied`** (thrown by `orDeny()`) extends `RequestException` (status 403),
  so denials render everywhere the same way — inside `LoadRecordPipe` or in a handler.

A worked policy:

```php
enum ChecklistAction implements PolicyAction {
    case View; case Edit; case Delete; case Share; case ManageCollaborators;
}

final class ChecklistPolicy implements Policy
{
    public function __construct(private ChecklistsQuery $query) {}

    public function consult(
        CurrentUser $user,
        PolicyAction $action,
        object $resource,
    ): Decision {
        assert($resource instanceof ChecklistRecord && $action instanceof ChecklistAction);
        $uid = $user->getUserId();

        return match ($action) {
            ChecklistAction::View =>
                $this->query->isAccessibleBy($resource->id, $uid) ? Decision::grant() : Decision::deny(),
            ChecklistAction::Edit =>
                $this->query->canEditBy($resource->id, $uid)
                    ? Decision::grant() : Decision::deny('You can only edit lists you own or edit.'),
            ChecklistAction::Delete, ChecklistAction::Share, ChecklistAction::ManageCollaborators =>
                $this->query->isOwnedBy($resource->id, $uid)
                    ? Decision::grant() : Decision::deny('Only the owner can do that.'),
        };
    }
}
```

Policy complements coarse RBAC (`RequirePermission`), it does not replace it —
permissions are *vertical* (does the user hold a capability), a policy is
*horizontal* (may the user touch this specific row).

### Wiring it up, top to bottom

You've seen the policy (`ChecklistPolicy`) and its actions (`ChecklistAction`). Here's
everything else, in the order it happens. All of it lives in the feature's service
provider:

```php
final class ChecklistsServiceProvider extends ServiceProvider
{
    // 1. Once, at startup: which Table loads a ChecklistRecord,
    //    and which Policy decides about one.
    public function boot(): void
    {
        $this->container->get(RecordRegistry::class)->for(
            ChecklistRecord::class,
            table: ChecklistsTable::class,
            policy: ChecklistPolicy::class,
        );
    }

    // 2. On the routes: which record each route works on,
    //    and which action it needs.
    public function routes(Router $router): void
    {
        $router->intoJunction('api.authed')
            ->group('/checklists/{id:uuid}')
                ->loads(ChecklistRecord::class)->policy(ChecklistAction::View)
                ->get('', [GetOneChecklist::class])
                ->patch('', [PatchUpdateChecklist::class])
                    ->policy(ChecklistAction::Edit)
                ->delete('', [DeleteDeleteChecklist::class])
                    ->policy(ChecklistAction::Delete)
            ->end();
    }
}
```

Read `for()` as "for this record, here's its table and its policy". Naming the
`table:` and `policy:` arguments isn't required, but it saves remembering the order.
(`policy:` is optional: a record that's only ever loaded, never checked, can leave it
out.)

`loads()` and `policy()` right after `->group(...)` set the default for every route in
the group; a `policy()` after a route changes the action for that route only. (The
[Routing](./routing#group-level-defaults) page walks through the overrides.)

**3. On each request** to one of those routes, the framework runs `LoadRecordPipe` just
before the route's last pipe, after the session and login pipes have filled in
`CurrentUser`:

1. **Load:** load the record whose id is in `{id}`, through `ChecklistsTable`.
   Missing → `404`.
2. **Consult:** ask `ChecklistPolicy` whether this user may do the route's action to
   that record. Denied → `403`.
3. **Bind:** put the record into the request's container.

**4. The route's pipe** asks for the record in its constructor and gets the one that
was just loaded and allowed. Nothing else to wire:

```php
final class DeleteDeleteChecklist implements Pipe
{
    public function __construct(
        // already loaded and allowed
        private ChecklistRecord $checklist,
        private ChecklistsTable $table,
        private Presenter $presenter,
    ) {}

    public function handle(
        Request $req,
        Response $res,
        array $args,
        callable $next,
    ): Response {
        $this->checklist->deleted_at = date('Y-m-d H:i:s');
        $this->table->update($this->checklist);
        return $res->withJson($this->presenter->success('Checklist deleted.'));
    }
}
```

A denied request stops at step 3, and the pipe is never even built (route pipes are
built only when the request reaches them; see [the request lifecycle](./concepts)). So
on a route that declares `loads()` and `policy()`, "forgot the ownership check" can't
happen.

## Why this shape

- **Split by cohesion, not by count.** A policy is one class per resource type: its
  actions all ask about the same kind of record, so they belong together. (An
  precondition is the opposite, one class per rule; see [Preconditions](./preconditions).)
- **`consult` / `Grant` / `Deny`** — you *consult a policy*; it *grants* or *denies*.
  Deliberately not "authorize" (collides with authZ) or Laravel's `Gate`+`Policy`
  split.
- The full rationale, the IDOR bugs that motivated it, and the alternatives
  considered are in **ADR 0004** in the repo (`docs/adr/`).

## See also

- [Authentication](./authentication): who the current user is.
- [Preconditions](./preconditions): rules that hold no matter who's asking.
- [Routing & Junctions](./routing) — the `loads()`/`policy()` route grammar.
- [Core Concepts](./concepts) — the request lifecycle and lazy pipe resolution.
- [Database](./database) — `Table` and `Record`, which loading builds on.
