# Principles

The *why* behind Handlr: the reasons things are shaped the way they are. When a design question comes up, these
are how it gets answered. They're also a fair way to decide whether Handlr is for
you: if you nod along, you'll be at home; if you don't, that's useful to know early.

**Heads up: there's a lot here.** Pipes, handlers, policies, scopes, containers: a whole
pile of new words, and a code example for nearly every one. Don't try to memorize it.
Skim it, keep what clicks, and keep moving. Every idea on this page gets its own page
later, and it'll make a lot more sense once you've seen it running. Grab a coffee. ☕
Let's go.

Every principle comes with code. Where there's a tempting wrong way, you'll see it
first (**Not this**), then the Handlr way (**This**). Where a principle gets dense,
there's an **In plain terms** note underneath it.

A few words mean one thing each on this page:

- **record:** one row of your data, loaded into an object (`ChecklistRecord`).
- **user:** whoever is making the request.
- **policy:** the class that answers "may this user take this action on this record?"
- **precondition:** a class that checks one **rule**, like "a checklist holds 100 items."
- **pipe** and **handler:** see [Core Concepts](/backend/concepts). A pipe deals with
  HTTP; a handler does the work.

## The backend: explicit, not magic

**Explicit over magic.** A class gets what it needs through its constructor
(*constructor injection*), never by reaching for a global. No facades (a class name
like `Auth::` that quietly looks up a shared object), no global helper functions, and no
folder of naming conventions you have to memorize before the first route works. To know
what a route does, read its pipe list; to know what a pipe needs, read its constructor.

**Not this:** where did `Auth` and `cache()` come from, and what do they need?

```php
public function handle(
    Request $req,
    Response $res,
    array $args,
    callable $next,
): Response {
    // a facade: a global in disguise
    $user = Auth::user();
    $lists = cache()->remember('lists', fn () => Checklist::all());
    // ...
}
```

**This:** the constructor tells you everything the pipe uses.

```php
public function __construct(
    private CurrentUser $currentUser,
    private CacheInterface $cache, // any PSR-16 cache you bind
    private ChecklistsTable $checklists,
    private Presenter $presenter,
) {}
```

> **In plain terms:** if you want to know how a request is handled, you can read it.
> Follow the route to its list of pipes; open a pipe and its constructor lists
> everything it depends on. Nothing is wired up by an invisible convention.

**Boring over clever.** Code here should be boring: obvious on first read and dull to
review. If a plain five-line version and a clever one-liner do the same thing, write the
five lines. Somebody has to read the clever one later (often you, six months on), and
they pay for it then. When in doubt, choose the version a tired developer understands at
a glance. It's the same instinct as "explicit over magic," pointed at your own code.

**Not this:**

```php
$done = array_sum(array_map(fn ($i) => (int) ($i->checked_at !== null || $i->skipped), $items)) === count($items);
```

**This:**

```php
$done = true;
foreach ($items as $item) {
    if ($item->checked_at === null && !$item->skipped) {
        $done = false;
        break;
    }
}
```

**Prefer objects you're handed; static methods are rare.** You almost never need a
static method like `SomeThing::doIt()`, because the container will hand you an object
instead: a shared one from the main container, or a this-request-only one from the
request's scope (more on scopes below). The codebase has a couple of static methods, on
purpose; the point is that they're rare and chosen. Mostly this is about testing: an
object you were handed can be swapped for a fake in one line, and a static call can't be
swapped at all.

**Not this:** the handler is welded to the real `TaxRates`, so a test can't swap it out.

```php
$tax = TaxRates::forState($input->state) * $input->subtotal;
```

**This:** the handler asks for a `TaxRates`, and a test hands it a fake one.

```php
public function __construct(
    private TaxRates $taxRates,
    private HandlerResult $result,
) {}

// in a test:
$handler = new PriceOrderHandler(
    new FakeTaxRates(['NC' => 0.0475]),
    new HandlerResult(),
);
```

**Interfaces say what a class does, not what it needs.** Handlr's interfaces leave the
constructor out, so your class can ask for whatever it needs. (A few base classes you
extend, like `Table` and `Query`, do have constructors; those are parent classes, not
interfaces.) One policy needs a query class; another needs a clock and a config value. Both implement the same `Policy`,
because `Policy` only cares about `consult()`. The one exception is on purpose:
`HandlerInput` *does* declare its constructor, because the framework builds your input
itself, straight from the request, so every input has to accept the same two arguments.
More on this on the [Container](/backend/container) page.

```php
interface Policy
{
    public function consult(
        CurrentUser $user,
        PolicyAction $action,
        object $resource,
    ): Decision;
}

// Two policies, two different constructors, one interface:
final class ChecklistPolicy implements Policy
{
    public function __construct(private ChecklistsQuery $query) {}
    // ...
}

final class EventPolicy implements Policy
{
    public function __construct(
        private Clock $clock,
        private Config $config,
    ) {}
    // ...
}
```

**One shape in, and it fails loud.** A method takes one shape of input. If `orderBy`
wants a list of `[column, direction]` pairs, it wants a *list*. Pass a single pair and it
throws with a clear message, instead of quietly wrapping it for you. We don't write "a
string here, an object there, or an array if you forget" methods, and we don't guess
which order you meant your arguments in. One shape is easier to learn and to predict
than a menu of shapes, and a wrong one fails right on the line you wrote.

**Not this:** one pair, not a list of pairs. It throws.

```php
$this->checklists->findWhere([], [], ['created_at', 'DESC']);
```

**This:** a list, even when the list holds one pair.

```php
$this->checklists->findWhere([], [], [['created_at', 'DESC']]);
```

The framework should still be easy to use: easy to read, and easy to predict. Quietly
fixing your slip doesn't make it easier; it makes it harder to tell what happened.
Default values are fine where a sensible default exists, and so is a real either/or,
where both shapes genuinely happen. What we leave out is the extra shape that exists
only to cover for a slip. And with AI writing more and more of the code that calls these
methods, exact types help: getting the shape right is something an AI is good at.

A handler is the plainest case. It takes a `HandlerInput` and nothing else. A pipe builds
one from the request, an event *is* one, and a handler with nothing to read gets
`new NoInput()`. A raw array would be one more shape to check for, and the check would
fail quietly: a missing key comes back as `null`, three calls later.

```php
public function handle(HandlerInput $input): ?HandlerResult

// yes: the input class names every field
$handler->handle(new DeletePermissionInput(['id' => $id]));

// TypeError, right here, not a null somewhere else
$handler->handle(['id' => $id]);
```

If you know Postel's law, "be liberal in what you accept," this may look like the
opposite, and it is, on purpose. Postel was writing about network protocols, where you
can't fix the other side's code. A framework is called from *your* code, which you can
fix. A strict signature and an error that names the fix cost you one edit now; a
framework that guesses costs you a bug you find later, somewhere else.

**The code teaches you how to use it.** Reading Handlr's code should teach you how to
use it. An error names the value that was wrong *and* the shape it wanted, so the message
tells you the fix instead of only saying something failed. A good error message says
three things: what happened, why it failed, and exactly what to do about it. A constructor is a dependency list: it tells you everything a pipe needs. A
route's pipe list is the request's story, read top to bottom. And because a signature
accepts one shape, the signature itself shows you the one way to call it. The aim is
that you learn the framework by looking at it, not by memorizing it.

Pass `orderBy` a single pair, as above, and the error points at the fix:

```
Invalid orderBy item at index 0. Expected: [column, direction?].
```

Item 0 is `'created_at'`, a string where a `[column, direction]` pair should be. Wrap the
pair in a list: `[['created_at', 'DESC']]`.

**Locality of behavior.** A Handlr app has plenty of files, and they're small on
purpose (see *One job per piece*, below). What you shouldn't have to do is chase *what
happens* across them: one place tells you which pieces run and in what order, and each
piece makes sense on its own when you open it. A route's behavior is its pipe list; a
component's behavior is the `data-*` attributes right there in the markup. HTMX folks
call this *locality of behavior*, and Handlr uses it on both sides: the backend keeps a
request's story in its pipe list, and the frontend keeps a behavior on the element it
affects. You jump between fewer files to understand one thing.

The route is the one place for a request. Read it top to bottom and you know what runs:

```php
// logged in, CSRF checked
$router->intoJunction('api.authed')
    ->group('/checklists/{id:uuid}')
        // load the checklist (or 404)
        ->loads(ChecklistRecord::class)
        // update it...
        ->patch('', [PatchUpdateChecklist::class])
            // ...if the policy says this user may edit it (or 403)
            ->policy(ChecklistAction::Edit)
    ->end();
```

The markup is the one place for a form:

```html
<form hx-post="/api/checklists" data-on-success="redirect" data-on-error="toast:Couldn't save.">
```

**One job per piece.** A pipe does one thing, a handler is one unit of business logic, a
policy answers every question about one kind of record, a precondition checks one rule.
Small pieces add up to a feature, and there's no 2,000-line class that does
everything. It's also what makes "read the code to learn it" work: a piece small enough
to hold in your head is a piece you can read.

**Not this:** one class that checks the login, validates, checks ownership, saves and
sends the email.

```php
final class ChecklistController
{
    public function update(int $id) { /* 200 lines */ }
}
```

**This:** each job is its own small piece, and the route puts the pieces in order.

```
Checklists/
├── ChecklistRecord.php
├── ChecklistsTable.php
├── ChecklistPolicy.php
├── ChecklistUnderItemLimit.php
├── UpdateChecklistInput.php
├── PatchUpdateChecklist.php
└── UpdateChecklistHandler.php
```

| File | What it's for |
|---|---|
| `ChecklistRecord.php` | the data |
| `ChecklistsTable.php` | load and save it |
| `ChecklistPolicy.php` | may this user view / edit / delete it? |
| `ChecklistUnderItemLimit.php` | one rule: a checklist holds 100 items |
| `UpdateChecklistInput.php` | is the input well formed? |
| `PatchUpdateChecklist.php` | the pipe: HTTP in, JSON out |
| `UpdateChecklistHandler.php` | the work |

**Pipes and handlers are built only when they're needed.** A route's pipes and its
handler aren't created up front. Each one is created only when the request actually
gets to it. That buys two things. First, speed: if an early pipe stops the request (not
logged in, bad CSRF token, policy says no), the pipes after it and the handler are never
even created, so a rejected request costs almost nothing. Second, safety, *if you put a
gate on the route*: when a login or policy pipe sits in front of the handler, a denied
request never reaches the handler, because the handler never gets created. That safety
comes from where the gate sits; no handler has to remember anything. But you
have to put the gate there. The framework makes it cheap and reliable; it doesn't do it
for you.

**Not this:** the login check lives inside the pipe. The pipe, and everything in its
constructor, gets built for every request, and the check only happens because this one
pipe remembered it.

```php
public function handle(
    Request $req,
    Response $res,
    array $args,
    callable $next,
): Response {
    if (!$this->currentUser->isAuthenticated()) {
        return $res->withJson(['status' => 'error'], Response::HTTP_UNAUTHORIZED);
    }
    // ...
}
```

**This:** the gate is on the route. A request that isn't logged in stops at
`RequireLoginPipe`, and `GetProfile` is never built.

```php
$router->group('/api', [StartSessionPipe::class, LoadCurrentUserPipe::class])
    ->through([RequireLoginPipe::class])
        ->get('/profile', [GetProfile::class])
    ->end()
->end();
```

**Bind to the request scope; resolve by type.** Every request gets its own small,
throwaway container, called a *scope*, that sits in front of the app's main container.
Ask the scope for a shared service (the database, the logger) and it passes the request
through to the main container, so everyone shares one. Anything a pipe puts *into* the
scope belongs to this request only and is thrown away when the request ends. That's how
one pipe hands something to the next: a pipe puts an object into the scope *by its
type*, and a later pipe (or the handler) names that type in its constructor and receives
that exact object. There's no "request bag" where you stash values under string keys
(`$request->get('thing')`) and hope you spelled the key the same way twice. And nothing
leaks from one request into the next, which matters most on servers that keep one PHP
process alive across many requests (RoadRunner, FrankenPHP worker mode), where a fresh
process per request isn't there to clean up after you.

**Not this:** a string key, one typo away from `null`, and no type to say what's in it.

```php
$request->set('current_team', $team);
// ...three files later...
$team = $request->get('currnet_team');
```

**This:** one pipe puts the team into the scope by its type...

```php
final class BindCurrentTeam implements Pipe
{
    public function __construct(
        private ContainerInterface $scope,
        private TeamsTable $teams,
    ) {}

    public function handle(
        Request $req,
        Response $res,
        array $args,
        callable $next,
    ): Response {
        $team = $this->teams->findById($args['team_id']);
        $this->scope->singleton(TeamRecord::class, $team);
        return $next($req, $res, $args);
    }
}
```

...and a later pipe or handler asks for the type and receives that exact team:

```php
public function __construct(private TeamRecord $team) {}
```

> **In plain terms:** a pipe can prepare something — say, load and authorize the record
> for `/things/{id}` — and drop it in a per-request box. The handler asks for the
> *type* in its constructor (`ThingRecord`) and receives the specific *instance*: the record
> the pipe already loaded for this request's `{id}`, already checked. Not a new, empty
> `ThingRecord`, and not a lookup the handler has to do itself.

**Small strict pieces keep the big ones working.** Some pieces are stricter than they
seem to need to be, on purpose, so something bigger stays correct. For example, the
container's `get()` and `has()` sound like they answer the same question, and they
don't. `get()` asks "can you give me one?" and builds almost any class on demand
(*autowiring*). `has()` asks "did somebody register this on purpose?" and never builds
anything. That sounds fussy, until you see what depends on it: a request's scope uses
`has()` to decide which requests to hand up to the main container and which to handle
itself. When a strict piece like that is doing its job, you never notice it.

```php
// registered on purpose
$container->singleton(Db::class, $db);

// works: nobody registered it, but get() builds one
$container->get(ChecklistsTable::class);

// true: registered above
$container->has(Db::class);

// false: get() can build it, but nobody registered it
$container->has(ChecklistsTable::class);
```

What depends on it: each request gets a scope, holding this request's checklist.

```php
$scope = $container->scope();
$scope->singleton(ChecklistRecord::class, $checklist);

$scope->get(Db::class);
// The main container has() Db, so the scope hands this up: every request shares the app's connection.

$scope->get(DeleteChecklistHandler::class);
// The main container doesn't has() [have] the handler, so the scope builds it here, and the
// handler's ChecklistRecord comes from the scope: this request's checklist.
```

If `has()` said yes to everything `get()` *could* build, the scope would hand the handler
up to the main container too, and the main container has never seen this request's
checklist.

## Authorization goes on the route

**A forgotten check is an IDOR bug, so the check goes on the route.** IDOR (*insecure
direct object reference*) is the bug where changing the id in a URL, `/checklists/41` to
`/checklists/42`, gets you somebody else's checklist, because the code loaded the
checklist by its id and never asked whether it was yours. In a multi-user app, where
everyone's rows sit side by side in the same tables, the only thing between your data and
theirs is an ownership check in the code, and a check each handler must *remember* to run eventually gets forgotten. So a route can declare its record and its
policy, and then the framework loads the record, consults the policy, and binds the
record in, before the handler runs. The handler can't act on a record it didn't
receive, so on routes that use this pattern, "forgot the ownership check" can't happen.

**Not this:** an IDOR bug. Any logged-in user can delete any checklist by changing the id.

```php
public function handle(
    Request $req,
    Response $res,
    array $args,
    callable $next,
): Response {
    $checklist = $this->checklists->findById($args['id']);
    $this->checklists->delete($checklist);
    return $res->withJson($this->presenter->success('Checklist deleted.'));
}
```

**This:** the route declares the record and the action, and the policy decides.

```php
->delete('/checklists/{id:uuid}', [DeleteDeleteChecklist::class])
    ->loads(ChecklistRecord::class)
    ->policy(ChecklistAction::Delete)
```

The route only *names* the record and the action. Once per kind of record, in a service
provider's `boot()`, you tell the framework which table loads a checklist and which
policy decides (see *Load → consult → bind*, below). Skip this and the first request
to the route fails with "No record registered for ChecklistRecord. Call
RecordRegistry::for() in a provider's boot()."

```php
public function boot(): void
{
    $this->container->get(RecordRegistry::class)
        ->for(ChecklistRecord::class, ChecklistsTable::class, ChecklistPolicy::class);
}
```

The policy is where "is this yours?" actually gets answered:

```php
final class ChecklistPolicy implements Policy
{
    public function __construct(private ChecklistsQuery $query) {}

    public function consult(
        CurrentUser $user,
        PolicyAction $action,
        object $checklist,
    ): Decision {
        return match ($action) {
            ChecklistAction::Delete => $this->query->isOwnedBy($checklist->id, $user->getUserId())
                ? Decision::grant()
                : Decision::deny('Only the owner can delete a checklist.'),
            // ...View, Edit, and the rest
        };
    }
}
```

And the pipe only ever sees a checklist the policy said yes to:

```php
final class DeleteDeleteChecklist implements Pipe
{
    public function __construct(
        // loaded, and the policy said yes, before this pipe was built
        private ChecklistRecord $checklist,
        private ChecklistsTable $checklists,
        private Presenter $presenter,
    ) {}
    // ...
}
```

**Only for routes that use this pattern.** The framework can't check what you didn't
declare. Nothing stops a handler from reading the `{id}` route param, calling
`findById()` itself, and doing its work, with no `loads()` or `policy()` on the route.
That handler runs fine, and that route has no wall. So make it a habit: a route with a
record id in it gets `loads()` and `policy()`, and a handler that looks a record up by
an id from the request is worth a second look in review.

> **In plain terms:** for a route like "edit *this* checklist," you don't load the
> checklist inside the handler and hope you remembered to check the owner. On the route,
> you declare two things: the record (the checklist) and the action (edit). The record's
> **policy** is the class that answers one question: may this user take this action on
> this record? So the framework loads the checklist, asks the checklist's policy whether
> this user may edit it, and only runs your code if the policy says yes. Your handler
> receives the checklist already loaded and already checked.

**Load → consult → bind.** Load: find the record, or 404. Consult: ask the
policy, and a no is a 403. Bind: hand the record to the handler. The record is loaded once and
checked once, instead of each handler calling `findById()` and hoping it remembers the
check. One call
in a service provider tells the framework how to do all three for one kind of record:

```php
$this->container->get(RecordRegistry::class)->for(
    ChecklistRecord::class,
    table: ChecklistsTable::class,
    policy: ChecklistPolicy::class,
);
```

**Group checks by what they share, not to keep the class count down.** Before a
request does anything, there are three different questions to answer:

- **Validation:** is the input well formed? (Is the title present, is the date a date?)
- **Precondition:** can this happen right now? (Is the user under their checklist limit? Is
  the order still open?)
- **Policy:** may *this user* do *this action* to *this record*? (May Sam edit checklist
  42?)

A policy is one class per kind of record (`ChecklistPolicy`), because view, edit and
delete on a checklist all look at the same things: who owns it, who it's shared with. A
precondition is one class per rule, because "under the checklist limit" and "order is still
open" have nothing to do with each other, and piling them into one `canDoStuff` class
just because they're both checks makes a class you can't name.

**Not this:** unrelated rules in one bag.

```php
final class ChecklistRules
{
    public function canAddItem(...) { ... }
    public function isUnderPlanLimit(...) { ... }
    public function canShare(...) { ... }
    public function isNotArchived(...) { ... }
}
```

**This:** one precondition per rule, each named for the rule it checks.

```php
final class ChecklistUnderItemLimit implements Precondition
{
    public function __construct(
        private ChecklistRecord $checklist,
        private ItemsQuery $items,
    ) {}

    public function check(): ?Violation
    {
        return $this->items->countFor($this->checklist->id) < 100
            ? null
            : new Violation('A checklist holds 100 items.', 'ITEM_LIMIT');
    }
}
```

**Policies add to roles and permissions; they don't replace them.** RBAC (*role-based
access control*) answers the broad question: does this user have a permission at all,
like `admin.access` or `checklists.edit`? A policy answers the narrow one: may this user
touch *this particular* checklist? You need both. An editor can edit checklists, but only
their own.

```php
$router->intoJunction('api.authed')
    // permission: may they edit checklists at all?
    ->group('/checklists/{id:uuid}', [new RequirePermissionPipe('checklists.edit')])
        ->loads(ChecklistRecord::class)
        ->patch('', [PatchUpdateChecklist::class])
            // policy: may they edit this one?
            ->policy(ChecklistAction::Edit)
    ->end();
```

**Names that read like English.** You *consult* a policy and it *grants* or *denies*.
A precondition's `check()` returns nothing when the rule holds, or a `Violation` that
carries its own reason. Method names should say what happens in plain words.

**Not this:** `true` or `false` tells you nothing about why.

```php
if (!$policy->isAllowed($user, 'edit', $checklist)) { /* ...why not? */ }
```

**This:**

```php
// A policy (ChecklistPolicy, above): may this user edit this checklist?
$decision = $checklistPolicy->consult($user, ChecklistAction::Edit, $checklist);
// Decision::grant(), or Decision::deny('Only the owner can do that.')

// A precondition (ChecklistUnderItemLimit, above): does the rule hold right now?
$precondition = new ChecklistUnderItemLimit($checklist, $itemsQuery);
$violation = $precondition->check();
// null if the rule holds, or a Violation that says why it doesn't
```

## Business logic doesn't know about HTTP

**Handlers return results instead of throwing.** A handler knows nothing about HTTP: no
`Request`, no `Response`. It takes validated input and *returns* a result (ok with data,
or failed with errors), instead of throwing an exception with a message in it. Whoever
called it decides what the result means: an HTTP pipe turns it into a JSON response,
while an event may not care about the result at all. Because the handler never touches
HTTP, the same handler can answer a web request *and* react to an event. A listener is
just a handler registered on an event name.

**Not this:** the handler reads the request and throws, so only a web request can use it.

```php
public function handle(Request $req): void
{
    if ($this->checklists->nameTaken($req->input('name'))) {
        throw new Exception('That name is taken.');
    }
    // ...
}
```

**This:** the handler returns a result, and the pipe decides what the result means for HTTP.

```php
// the handler
if ($this->checklists->nameTaken($input->name)) {
    return $this->result->fail(['name' => ['That name is taken.']]);
}
return $this->result->ok(['id' => $checklist->id]);

// the pipe
$result = $this->handler->handle($input);
return $result->success
    ? $res->withJson($this->presenter->withData($result->data)->success())
    : $res->withJson($this->presenter->validationError(null, $result->errors), Response::HTTP_UNPROCESSABLE_ENTITY);
```

A handler can also listen for an event, with no HTTP anywhere:

```php
public function events(): array
{
    return ['checklist.item.checked' => [MarkChecklistCompletedListener::class]];
}
```

**The session and cookies are HTTP too.** They arrive with a request and leave with a
response, so they belong to pipes, the same as `Request` and `Response`. A handler gets
what it needs from its input, and anything that has to go back out to the browser comes
back in its result. The pipe reads the session into the input and writes the result into
the session and cookies. A listener is the clearest case: an event can fire from a
command-line script, where there's no session and no cookie at all.

**Not this:** the handler reaches up for the session and sets a cookie itself.

```php
public function handle(HandlerInput $input): HandlerResult
{
    $userId = $this->session->get('user_id');
    $this->rememberTokens->forget($userId);
    setcookie('remember_token', '', ['expires' => time() - 3600]);
    $this->session->destroy();

    return $this->result->ok();
}
```

**This:** the pipe hands the handler the user, and does the HTTP part itself.

```php
// the handler: forget this user's remember-me token
public function handle(LogoutInput|HandlerInput $input): HandlerResult
{
    if ($input->user_id !== null) {
        $this->rememberTokens->forget($input->user_id);
    }

    return $this->result->ok();
}

// the pipe
$this->handler->handle(new LogoutInput(['user_id' => $this->session->get('user_id')]));
$this->session->destroy();

return $response->withCookie($this->cookies->forget('remember_token'));
```

> **In plain terms:** if a handler needs to know who's logged in, the pipe tells it. The
> app skeleton has a test (`tests/Feature/HandlerBoundaryTest.php`) that fails when a
> handler asks for the request, the response, the session or a cookie.

## The frontend is a toolkit, not a framework

**Your app calls it; it doesn't run your app.** A framework takes over: it owns
startup and decides when your code runs. A toolkit is a box of functions your code calls
when it wants them. The frontend is a toolkit on top of HTMX, and anything new added to
it stays that shape: something your app calls, not something your app has to plug
itself into.

**Not this:** (what a framework would ask of you)

```js
new HandlrApp({ mount: '#app', routes, plugins: [modals, toasts] }).start();
```

**This:** call what you need, when you need it.

```js
import { openFormModal } from '@phillipsharring/handlr-frontend';

openFormModal({ /* ... */ });
```

**Importing it does nothing; turning things on is up to you.** Importing the package
runs no code. You take only the functions you call, and your bundler leaves the rest out
of the file it ships. If you want the usual setup turned on all at once, import
`./init`. Anything new added to the package follows the same rule: it's a function you
import, or an `initX()` you call, never a file that switches itself on when imported.

```js
// Nothing runs. You get functions, and the bundle keeps only the ones you use.
import { onAfterSwap, getRouteParams } from '@phillipsharring/handlr-frontend';

// The usual setup, all at once: CSRF, boosted navigation, auth state, form responses.
import '@phillipsharring/handlr-frontend/init';
```

**One global.** The package claims exactly one global (`window.htmx`, a single shared
instance). It does not create `window.App`; your app builds that namespace and hangs on
it only what it wants.

```js
import * as HF from '@phillipsharring/handlr-frontend';

window.App = {
    ui: { openFormModal: HF.openFormModal, toast: HF.HandlrToast },
};
```

**Attributes before script; fill HTMX's gaps, don't wrap it.** HTMX lets you describe a
request with attributes (`hx-get`, `hx-target`) instead of writing JavaScript. Handlr
does the same for what happens *after* the response and for small click behaviors
(redirect, show a toast, reveal a thank-you message, copy to the clipboard), with a few
`data-*` attributes such as `data-on-success="toast:Saved"`. When an attribute can't
express it, there's a small registry where you write the JavaScript yourself. Reach for
an attribute first; write script only when you have to.

**Not this:**

```js
document.querySelector('#signup').addEventListener('htmx:afterRequest', (e) => {
    if (e.detail.successful) document.querySelector('#thanks').classList.remove('hidden');
});
```

**This:**

```html
<form hx-post="/api/signup" data-on-success="reveal:#thanks">…</form>
<div id="thanks" class="hidden">You're on the list.</div>
```

**When no attribute can say it:** register an action once, then use it from markup.

```js
import { registerAction } from '@phillipsharring/handlr-frontend';

registerAction('archive-toggle', (el, event) => { /* … */ });
```

```html
<button data-action="archive-toggle">Archive</button>
```

**Straight-HTMX is a supported option; API/JSON is the default.** By default the
backend returns JSON and the browser renders it with templates. *Straight-HTMX* means the
backend returns finished HTML instead and HTMX drops it into the page. Both work, side by
side in one app; JSON is what the skeleton starts with.

**JSON (the default):** the API returns data, and a template on the page renders it.

```html
<ul hx-get="/api/widgets" hx-trigger="load" handlebars-array-template="widget-tpl"></ul>
```

**Straight-HTMX:** the route renders a view, and HTMX swaps in the HTML.

```php
$router->get('/widgets', [new ViewPipe('widgets')]);
```

## Packaging and boundaries

**Build your app out of service providers.** A *service provider* is one class that
plugs one feature into your app: its routes, its event listeners, its container
bindings, and its database migrations, all declared in one place. Your own features are
service providers. (In the skeleton, login and signup live in `AuthServiceProvider`.)
Optional add-ons, like A/B testing, are service providers too, packaged as
**modules** you install. It's the same shape either way, so a feature you build for one
app can become a module for all your apps without rewiring it. You don't *have* to
package anything as a module; the point is that you could, any time, for free.

One provider is one whole feature:

```php
final class ChecklistsServiceProvider extends ServiceProvider
{
    public function routes(Router $router): void
    {
        $router->intoJunction('api.authed')
            ->group('/checklists')
                ->get('', [GetChecklistsList::class])
                ->post('', [PostCreateChecklist::class])
            ->end();
    }

    public function events(): array
    {
        return ['checklist.item.checked' => [MarkChecklistCompletedListener::class]];
    }

    public function migrationPaths(): array
    {
        return [__DIR__ . '/migrations'];
    }
}
```

And the app is the list of its providers. Turning a feature on or off is one line:

```php
// backend/app/config.php
'providers' => [
    App\Auth\AuthServiceProvider::class,
    App\Checklists\ChecklistsServiceProvider::class,
    // the A/B testing module: same shape, installed as a package
    Handlr\Module\Ab\AbServiceProvider::class,
],
```

This is also why the framework itself stays small. `handlr-backend` doesn't put any
tables of its own in your database; even the sessions and users tables are migrations in
*your* app, where you can read and change them. That holds even for the features that
reach across your whole app, the kind some frameworks build in: an audit log of every
change, or undo for any edit. Handlr doesn't ship those switched off behind a setting.
It gives you a hook, and your provider brings the feature and its table.

The hook for those two is the `ChangeRecorder`. Every time a table saves or deletes a
record, it tells the `ChangeRecorder`. Out of the box that's a `NullRecorder`, which
ignores the news, so the hook costs one cheap check per write and nothing more. An
audit-log provider swaps in a recorder that writes each change to *its* table. An app
that never adds the audit log never gets the table. (The same is true of real modules
today: an app that never adds the A/B testing module never gets its tables.)

**Domain-driven by default, but your layout is yours.** The recommended shape is to group
a feature's pieces — its record, table, queries, pipes, handlers, policy, and listeners —
in one domain folder, with a **service provider** tying it to the framework (routes,
events, bindings). That service provider is the *one* thing the framework actually
requires (see above). Everything else is convention: organize by type (`Records/`, `Tables/`, `Pipes/`) instead of by
feature if you prefer; the framework has no opinion about your folders. We reach for DDD
(*domain-driven design*: group code by what it's about, not by what kind of class it is)
because it keeps a feature's files together and its provider easy to find, not because the
framework enforces it.

**By feature (recommended):**

```
app/
├── Checklists/
└── Teams/
```

Each folder holds its feature's record, table, policy, pipes and handlers, plus its
service provider (`ChecklistsServiceProvider`, `TeamsServiceProvider`).

**By type (also fine):**

```
app/
├── Records/
├── Tables/
├── Policies/
├── Pipes/
└── Providers/
```

**Frontend and backend share one version number.** The frontend runtime and the backend
framework are always released together at the same version, so "which frontend goes with
which backend" has one answer: the same number. A module works the same way: one repo,
a frontend half on npm and a backend half on Composer, always the same version.
`composer run module:install -- ab` installs both halves at the matching version. Then
you add the module's provider to your `providers` list and run its migrations; the installer
prints both steps.

```js
// frontend/package.json
"@phillipsharring/handlr-frontend": "^0.19.0"

// backend/composer.json
"phillipsharring/handlr-backend": "^0.19.0"
```

**Build and runtime are separate, and dev matches prod.** `handlr-build` turns your
pages and components into plain HTML files. `handlr-frontend` is the JavaScript that runs
in the browser. They're separate packages on purpose: a static site can use the build
package alone, and add the browser package later without the HTML changing. The dev
server and the production build both use the same rendering code, so what you see locally
is what ships.

```js
// package.json for a static site: the build package, and no browser runtime at all.
"devDependencies": { "@phillipsharring/handlr-build": "^0.19.0" }
```

**Browser code never imports `node:*`.** Code that runs in the browser and code that
runs at build time (which can read files from disk) live in separate files, with
separate import paths. Mixing them once broke a production build, so now it's a rule.

**Not this:** a browser file that reaches for the filesystem. The production build breaks.

```js
// src/app.js (runs in the browser)
import { readdirSync } from 'node:fs';
```

**This:** each side imports from its own entry.

```js
// vite.config.js (runs at build time, and has a filesystem)
import { resolveModuleDirs } from '@phillipsharring/handlr-build/module-dirs';

// src/app.js (runs in the browser)
import { initModules } from '@phillipsharring/handlr-build/modules';
```

**Known debt is written down, so nobody copies it.** A few older frontend modules still switch
themselves on the moment they're imported, which breaks the "nothing runs until you call
it" rule. That's written down as debt, with the plan to fix it, so nobody mistakes it for
the pattern.

**Not this:** (the old pattern) importing the file is enough to switch it on.

```js
// sortable.js
document.addEventListener('htmx:afterSettle', wireSortables);
```

**This:** (the pattern for new code) nothing happens until you call it.

```js
// sortable.js
export function initSortable() {
    document.addEventListener('htmx:afterSettle', wireSortables);
}
```

## Changes go forward

When something changes, Handlr moves forward and says how to follow. It doesn't keep a
way back, and it doesn't keep the old way running alongside the new one.

**Your database.** A migration that has run somewhere real is history. To change a table,
you write a new migration; you never undo an old one. There's no `down()` and no rollback,
because undoing a migration on real data destroys it (the `down()` for "create a table" is
`DROP TABLE`), and code that only runs in an emergency is code nobody has tested. While a
migration is still only on your machine, edit it and rebuild your local database with
`composer run fresh`. See [Migrations & Seeders](/backend/migrations#migrations-only-go-forward).

**Not this:** a way back that deletes data.

```php
public function down(): void
{
    $this->exec('DROP TABLE IF EXISTS `widgets`');
}
```

**This:** the next change is a new migration.

```php
class Migration_20261218090000_AddColorToWidgets extends BaseMigration
{
    public function up(): void
    {
        $this->exec('ALTER TABLE `widgets` ADD `color` VARCHAR(20) NULL');
    }
}
```

**The framework.** Before 1.0, when Handlr renames or removes something, the next release
does it outright. There's no deprecated alias kept around "for compatibility", and no plan
spread over several releases. The CHANGELOG lists every breaking change with a
**To upgrade** note that tells you exactly what to change. Two names for one thing means
two things to read, to document and to get wrong.

**Not this:** the old name kept alive next to the new one.

```php
public function readOnlyColumns(): array
{
    // $computed still works, for now...
    return [...$this->readOnly, ...$this->computed];
}
```

**This:** one name, and the CHANGELOG says what to change.

```markdown
### Changed (breaking)

- `Record::$computed` is now `$readOnly`. **To upgrade:** rename it in your Records.
```

## What we deliberately leave out

Handlr says no to some things on purpose. Usually the reason is that there's already a
simple way to do the thing, and wrapping it in more framework would hide more than it
helps.

**No query builder.** The framework writes only simple SQL itself: create, read, update,
delete, and basic lookups. Anything past that goes in a query class, where you write the
SQL yourself. SQL is already a good language for asking a database questions, and a
query builder (PHP methods chained together to produce SQL) only imitates it. That
imitation stops being enough the moment a query gets interesting, and then you're
fighting the builder to get the SQL you could have just written.

**Not this:**

```php
DB::table('checklists')->where('id', $id)->where('user_id', $uid)->count() > 0;
```

**This:**

```php
final class ChecklistsQuery extends Query
{
    public function isOwnedBy(
        string $checklistId,
        string $userId,
    ): bool {
        $sql = <<<'SQL'
            SELECT 1
            FROM   `checklists`
            WHERE  `id` = ?
            AND    `user_id` = ?
            SQL;
        return $this->exists($sql, [
            $this->uuidToBin($checklistId),
            $this->uuidToBin($userId),
        ]);
    }
}
```

**No heavyweight ORM.** An ORM maps database rows to objects, and the heavy ones also
load related rows for you the moment you touch a property. Handlr doesn't. A record is
plain data, and a table loads and saves records. Nothing runs a query behind your back,
so you can see everything that hits the database, because you wrote it.

**Not this:** it looks like reading a property, but it's one query per checklist.

```php
foreach ($checklists as $checklist) {
    echo count($checklist->items);
}
```

**This:** one query, and you can see it, because it's in your query class.

```php
// SELECT checklist_id, COUNT(*) ... GROUP BY checklist_id
$counts = $this->items->countsFor($checklistIds);
```

**No template language.** Views are plain `.php` files. PHP is already a templating
language: `<?= ?>` prints a value, `foreach` loops, and `Escape::html()` makes a value safe
to print. There's no second syntax to learn, and no compile step. See
[Views](/backend/views).

**Not this:** a second language to learn, on top of the one you're writing.

```php
{{ $checklist->name }}
@foreach ($items as $item)
```

**This:** the language you already know.

```php
<?= Escape::html($checklist->name) ?>
<?php foreach ($items as $item): ?>
```

**Other databases are mostly up to your queries.** The framework writes only simple SQL
that works almost anywhere, and every interesting query already lives in *your* query
classes. So moving an app to PostgreSQL or SQLite mostly means rewriting those queries
for that database. Making the framework's own small bit of SQL work on other databases is
[on the roadmap](/roadmap), and it won't need a query builder.

```sql
-- MySQL quotes names with backticks; PostgreSQL wants double quotes.
-- The query is yours, so the change is yours to make, in your query class.
SELECT 1 FROM "checklists" WHERE "id" = ? AND "user_id" = ?
```

---

*Kindred spirits:* Rust, Go, and Elm work the same way: strict about the shape of what
you pass, and generous with the error message when you get it wrong. Handlr does that for
PHP and HTMX.

*Where these come from:* the [Architecture Decision Records](https://github.com/phillipsharring/handlr-mono/tree/main/docs/adr)
(ADR 0001–0004) capture the debates and trade-offs behind them in full.
