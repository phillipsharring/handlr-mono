# Preconditions

A **precondition** is a rule that must hold before something can happen: a checklist
holds at most 100 items, a deleted list can't be shared, a free account gets 10 lists.
It's the usual computing term: the thing that has to be true *before* an operation runs.

The key thing about a precondition: **it doesn't matter who's asking.** A checklist with
100 items is full for its owner, for a collaborator and for an admin alike. That's what
separates it from a [policy](./authorization#policies-may-this-user-do-this-to-this-record):

| | Asks | Depends on |
|---|---|---|
| **Policy** | *who wants to know?* May this user do this to this record? | the user and the record |
| **Precondition** | *can this happen right now?* No matter who's asking. | the state of things |

A policy says "not you". A precondition says "not now, not for anyone". Even a plan limit
works this way: it's about the account's situation, so everyone on the free plan gets
the same answer.

Why have a framework piece for something this small? The value is the shape: one class
per rule, and a failure that carries its reason. With that, every app's rule checks
look and read the same.

```php
namespace Handlr\Preconditions;

interface Precondition
{
    // null when the rule holds, or a Violation that says why it doesn't
    public function check(): ?Violation;
}
```

`Violation` carries a `message` and an optional `code` (an
[error code](./api-responses#error-codes) of your own, like `ITEM_LIMIT`). `null` is the
boring "fine" case; a `Violation` carries the reason with it.

## One class per rule

Each rule gets its own class, named for the rule it checks: `ChecklistUnderItemLimit`,
`ChecklistNotDeleted`, `PlanIncludesImport`. Not one class with a bag of `can*()`
methods. Rules that have nothing to do with each other don't belong together just
because they're about the same kind of record.

```php
final class ChecklistUnderItemLimit implements Precondition
{
    public function __construct(
        private ChecklistRecord $checklist,
        private ItemsQuery $items,
    ) {}

    public function check(): ?Violation
    {
        if ($this->items->countFor($this->checklist->id) < 100) {
            return null;
        }

        return new Violation('A checklist holds 100 items.', 'ITEM_LIMIT');
    }
}
```

Notice there's no user anywhere in it.

## Where you check one

A precondition isn't a pipe, so it doesn't go in a route's pipe list. You inject it and
call `check()` yourself, usually at the top of the route's pipe, before building the
input:

```php
final class PostImportChecklist implements Pipe
{
    public function __construct(
        private ImportChecklistHandler $handler,
        private Presenter $presenter,
        private PlanIncludesImport $planIncludesImport,
    ) {}

    public function handle(
        Request $request,
        Response $response,
        array $args,
        callable $next,
    ): Response {
        if ($violation = $this->planIncludesImport->check()) {
            return $response->withJson(
                $this->presenter->error(
                    $violation->message,
                    $violation->code ?? ErrorCode::PreconditionFailed,
                ),
                Response::HTTP_CONFLICT,
            );
        }

        // ...build the input, call the handler...
    }
}
```

The pipe is the right place when the answer is an HTTP one: which status code, which
message, maybe an "upgrade" prompt. If the rule must hold no matter who calls the handler
(a web request, an event, a command), check it in the handler instead and return a
failed result:

```php
if ($violation = $this->underItemLimit->check()) {
    return $this->result->fail([$violation->message]);
}
```

> [!WARNING] Before 0.21 these were invariants
> `Handlr\Invariants\Invariant` is now `Handlr\Preconditions\Precondition`, and
> `Violation` moved with it. Why the rename: in computing, an invariant is something
> that's *always* true of your data ("every item belongs to a checklist"), and it
> belongs with the data itself, as a database constraint or in the code that changes the
> record. A precondition is checked *before* one action, which is what these are.


## See also

- [Authorization](./authorization): rules that *do* depend on who's asking.
- [API Responses](./api-responses): `error()` and its codes, the response for a broken rule.
- [Principles](/principles): why it's one class per rule.
