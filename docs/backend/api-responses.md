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
`meta` appear when set. An error response always has a `code` too (see
[Error codes](#error-codes)):

```json
{ "status": "error", "code": "POLICY_DENIED", "message": "Only the owner can do that." }
```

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
| `validationError(?string $message = null, array $fieldErrors = [], $code = ErrorCode::ValidationFailed)` | `error` | input failed validation: carries a per-field error map |
| `error(?string $message = null, $code = ErrorCode::Error)` | `error` | anything else that failed: not found, not allowed, a precondition that failed. A message and a code |

```php
// validation failure (422) — field-keyed
return $res->withJson(
    $this->presenter->validationError('Please fix the errors below.', $errors),
    Response::HTTP_UNPROCESSABLE_ENTITY
);

// business-rule failure: no field map, but a code the frontend can branch on
return $res->withJson(
    $this->presenter->error(
        'You have reached the free-plan limit of 10 lists.',
        ErrorCode::PreconditionFailed,
    ),
    Response::HTTP_CONFLICT
);
```

Why two error builders? Because the frontend shows them differently.
`validationError()` carries an `errors` map keyed by field (`{"email": ["The email
field is required."]}`), and the frontend puts each message next to its form field.
`error()` carries one `message`, which the frontend shows as a toast. A form that
failed its rules needs the first; everything else uses the second. See [HTMX Patterns](/frontend/htmx#inline-form-errors).

## Error codes

Every error response carries a `code`. The `message` is for people and can change
whenever you like; the `code` is the contract the frontend branches on. It's always
there, so the frontend never has to ask whether it is: an error you build without one
gets `ERROR`.

The framework's codes live in the `Handlr\Api\ErrorCode` enum:

| Code | Sent when | Status |
|---|---|---|
| `ERROR` | nothing more specific applies (the default) | any |
| `BAD_REQUEST` | the request was malformed, like an unreadable JSON body | 400 |
| `VALIDATION_FAILED` | input failed its rules (`validationError()`) | 422 |
| `UNAUTHENTICATED` | nobody is logged in (`RequireLoginPipe`) | 401 |
| `CSRF_TOKEN_MISMATCH` | the CSRF token was missing or stale; retrying works | 403 |
| `ORIGIN_REJECTED` | a state-changing request came from another origin | 403 |
| `FORBIDDEN` | a 403 with no more specific reason | 403 |
| `PERMISSION_DENIED` | the user lacks a permission the route requires | 403 |
| `POLICY_DENIED` | a policy denied this action on this record | 403 |
| `NOT_FOUND` | no such route or record | 404 |
| `PRECONDITION_FAILED` | a [precondition](./preconditions) failed | usually 409 |
| `SERVER_ERROR` | something broke on the server | 500 |

Your app can have its own codes. Pass your own string-backed enum, or a plain string:

```php
enum BillingError: string
{
    case CardDeclined = 'CARD_DECLINED';
}

$this->presenter->error('Your card was declined.', BillingError::CardDeclined);
$this->presenter->error('A checklist holds 100 items.', 'ITEM_LIMIT');
```

Use `SCREAMING_SNAKE_CASE` so app codes look like the framework's.

The frontend has the same list as `ErrorCode` (a test keeps the two in sync), plus
`readError()`, which pulls `{ code, message }` out of an XHR, a parsed body, or a JSON
string:

```js
import { ErrorCode, readError } from '@phillipsharring/handlr-frontend';

const error = readError(xhr);
if (error?.code === ErrorCode.POLICY_DENIED) {
    // ...
}
```

The frontend's own 403 handling uses it: a `CSRF_TOKEN_MISMATCH` shows "Session
expired, please try again", and any other 403 shows its message (see
[Auth State](/frontend/auth-state#login-modal-401-403-handling)).

## Errors thrown as exceptions

You don't have to call the Presenter for every error. Anything that throws a
`RequestException` subclass (`RecordNotFound` (404), `PolicyDenied` (403), a bad
JSON body (400)) is caught by the global `ErrorPipe`, which builds the response with
the Presenter for you, at the exception's status, with no per-handler code. That's why [record loading and policy](./authorization)
failures need no wiring in the handler: they short-circuit as exceptions and the
`ErrorPipe` formats them. Reach for the Presenter's error builders when the failure
is a *value your handler computed* (validation, a precondition); let exceptions handle
the *structural* failures (missing record, denied policy).

A `RequestException` picks its code from its status (`404` is `NOT_FOUND`, `403` is
`FORBIDDEN`, and so on), and `RecordNotFound` and `PolicyDenied` set their own. To send
a specific one, pass it:

```php
throw new RequestException('Your card was declined.', 402, errorCode: BillingError::CardDeclined);
```

## Server errors and debug details

Any other exception is a bug, not an answer. The `ErrorPipe` logs it and sends a `500`
with a generic message:

```json
{ "status": "error", "code": "SERVER_ERROR", "message": "Something bad happened." }
```

The exception's own message never reaches the client, because it can hold SQL, file
paths, or other internals. In debug mode the response also carries the real message
and a `debug` block (exception class, file, line, trace), so you can see what broke.

Debug mode is on only when **both** of these are true:

- `APP_DEBUG=true`, and
- `APP_ENV` is set to something other than `production`.

Both fail closed. With no `APP_ENV` at all, the app counts as production, so an
`APP_DEBUG=true` left in a production `.env` shows nothing. Set `APP_ENV=local` (or
`development`, `staging`, anything but `production`) on the machines where you want the
details. `Handlr\Config\Environment` holds the rule; inject it if your own code needs
to ask `isProduction()` or `isDebug()`.

## See also

- [Core Concepts](./concepts) — `HandlerResult` and how a pipe maps it to a response.
- [Validation](./validation) — producing the field-error map for `validationError`.
- [Authorization](./authorization) — the exceptions the `ErrorPipe` renders.
