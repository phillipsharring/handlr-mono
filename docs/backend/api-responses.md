# API Responses (Presenter)

A **response envelope** is the one shape every JSON response from an API shares: a
status, maybe a message, the data, and maybe some information about the data. Without
one, every endpoint invents its own, and the frontend needs a special case for each.

The class that builds it is the **Presenter**, a name borrowed from patterns like
Model-View-Presenter, where the presenter is the piece that turns data into what gets
shown.

Every JSON response an app returns shares one envelope, built by the **Presenter**
(`src/Api/Presenter.php`). A consistent shape is what lets the frontend's
[client-side templates](/frontend/htmx) and toast/error handling work the same way
on every endpoint.

## The envelope

```json
{
  "status": "success",
  "message": "Checklist created.",
  "data":  { "...": "..." },
  "meta":  { "page": 1, "total": 12 }
}
```

`status` is always one of `success`, `warning`, or `error`. `message`, `data`, and
`meta` appear when set.

`data` is either **one object** or **an array of objects**, depending on how you set it
(below):

```json
{ "status": "success", "data": { "id": "0193a1b2-…", "name": "Groceries" } }
```

```json
{
  "status": "success",
  "data": [
    { "id": "0193a1b2-…", "name": "Groceries" },
    { "id": "0193a1b2-…", "name": "Packing" }
  ]
}
```

An empty list leaves `data` out of the response entirely, rather than sending `[]`, so
treat a missing `data` as "nothing to show".

## Building a response

The Presenter is fluent — set data, then call a terminal builder that returns the
array:

```php
// a collection
return $res->withJson(
    $this->presenter->withData($rows)->withMeta($pageMeta)->success()
);

// a single record
return $res->withJson(
    $this->presenter->fromRecord($checklist)->success('Saved.')
);
```

### Setting data

| Call | `data` becomes | Use it for |
|---|---|---|
| `withData(array $items)` | an array | a list: Records or plain rows, each one becomes an object |
| `fromRecord(Record $r)` | one object | one Record: it goes through the Record's `toArray()`, so UUIDs are strings and anything your `toArray()` adds is included |
| `withSingleData(array $row)` | one object | one plain array that isn't a Record: a row from a `Query`, or something the handler put together |
| `withMeta(array $meta)` | (sets `meta`) | pagination, sort state, totals |
| `only([...])` | (filters) | an allow list: only these columns appear |
| `without([...])` | (filters) | a deny list: these columns are removed (`only` wins if both are set) |

The difference between the two single-object calls is where the data comes from:

```php
// a Record you loaded
$this->presenter->fromRecord($checklist)->success();

// an array that isn't a Record
$this->presenter->withSingleData([
    'total' => $total,
    'done'  => $done,
])->success();
```

Every item goes through the `only`/`without` filters, and Records through their
`toArray()`, so you never hand the client a raw database row.

### Terminal builders

| Call | `status` | Use for |
|---|---|---|
| `success(?string $message = null)` | `success` | the happy path |
| `warning(?string $message = null)` | `warning` | succeeded, but flag something |
| `validationError(?string $message = null, array $fieldErrors = [])` | `error` | input failed validation — carries a per-field error map |
| `error(?string $message = null)` | `error` | anything else that failed: not found, not allowed, a precondition that failed. Just a message |

```php
// validation failure (422) — field-keyed
return $res->withJson(
    $this->presenter->validationError('Please fix the errors below.', $errors),
    Response::HTTP_UNPROCESSABLE_ENTITY
);

// business-rule failure — no field map
return $res->withJson(
    $this->presenter->error('You have reached the free-plan limit of 10 lists.'),
    Response::HTTP_CONFLICT
);
```

Why two error builders? Because the frontend shows them differently.
`validationError()` carries an `errors` map keyed by field (`{"email": ["The email
field is required."]}`), and the frontend puts each message next to its form field.
`error()` carries one `message`, which the frontend shows as a toast. A form that
failed its rules needs the first; everything else uses the second. See [HTMX Patterns](/frontend/htmx#form-errors).

## Errors thrown as exceptions

Not every error goes through the Presenter. Anything that throws a
`RequestException` subclass — `RecordNotFound` (404), `PolicyDenied` (403), a bad
JSON body (400) — is caught by the global `ErrorPipe` and rendered at its status,
with no per-handler code. That's why [record loading and policy](./authorization)
failures need no wiring in the handler: they short-circuit as exceptions and the
`ErrorPipe` formats them. Reach for the Presenter's error builders when the failure
is a *value your handler computed* (validation, a precondition); let exceptions handle
the *structural* failures (missing record, denied policy).

## See also

- [Core Concepts](./concepts) — `HandlerResult` and how a pipe maps it to a response.
- [Validation](./validation) — producing the field-error map for `validationError`.
- [Authorization](./authorization) — the exceptions the `ErrorPipe` renders.
