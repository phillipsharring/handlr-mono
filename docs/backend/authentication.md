# Authentication

**Authentication** answers one question: *who is making this request?* That's all this
page covers: sessions, logging in, and knowing who the current user is.

Any app with accounts needs this, and sessions and login checks are easy to get subtly
wrong in ways that turn into security holes, so it's in the framework.

What that user is then *allowed* to do is a different question, **authorization**, on
its own page: [Authorization](./authorization). Handlr keeps the two words apart on
purpose, in the docs and in the code: `Handlr\Authentication` for who you are,
`Handlr\Permissions` and policies for what you may do.

## CurrentUser

`CurrentUser` (`src/Authentication/CurrentUser.php`) holds who is logged in for this
request, or nobody:

```php
$currentUser->setUserId('0193a1b2-…');

$currentUser->getUserId();
// '0193a1b2-…', or null when nobody is logged in

$currentUser->isAuthenticated();
// true when there's a user id
```

`LoadCurrentUserPipe` fills it in from the session. Anything that needs to know the user
asks for `CurrentUser` in its constructor: a pipe, a handler, a policy.

## Session pipes

Wire these into a junction so a family of routes shares them (see
[Routing](./routing#junctions)):

- **`StartSessionPipe`** (`Handlr\Session`) starts the session.
- **`LoadCurrentUserPipe`** reads `user_id` from the session and fills in `CurrentUser`.
  It doesn't turn anyone away; it only records who, if anyone, is here.
- **`RequireLoginPipe`** turns away anyone who isn't logged in, with a `401` and the
  `UNAUTHENTICATED` [error code](./api-responses#error-codes). It never redirects, which keeps it HTMX-safe: the frontend
  catches the 401 and shows a login prompt (see [Auth State](/frontend/auth-state)).

```php
$router->group('/api', [CorsPipe::class])
    ->through([StartSessionPipe::class, LoadCurrentUserPipe::class])
        // knows the user if there is one; anyone may call these
        ->junction('api.public')
        ->through([RequireLoginPipe::class])
            // logged-in users only
            ->junction('api.authed')
        ->end()
    ->end()
->end();
```

## Where sessions are stored

By default, session data lives in your database's `sessions` table, through
`DatabaseSessionDriver`. That means sessions survive across worker processes and can be
ended from the server.

You can store them somewhere else (files, Redis, a cache service) by registering your
own PHP `SessionHandlerInterface` in the app's bootstrap or a provider's `register()`.
The Kernel uses yours instead of the database driver:

```php
// in a service provider
public function register(): void
{
    $this->container->bind(SessionHandlerInterface::class, RedisSessionHandler::class);
}
```

On PHP 8.6, a session handler should also implement `SessionIdInterface` and
`SessionUpdateTimestampHandlerInterface`, as `DatabaseSessionDriver` does; without them,
PHP prints a deprecation warning on every request.

How the session **id** travels between browser and server (a cookie, or a header for
apps without cookies) is a separate, also replaceable piece: `SessionTransport`. See
ADR 0005.

## Logging in and out

Logging in is an ordinary handler: check the credentials, then put the user's id in the
session, where `LoadCurrentUserPipe` finds it on the next request. Logging out destroys
the session. [handlr-module-auth](https://github.com/phillipsharring/handlr-module-auth),
which the skeleton uses, does exactly this in its `Login` and `Logout` folders. The
frontend keeps its own copy of who's logged in and refreshes it when it needs to (see
[Auth State](/frontend/auth-state)).

## CSRF

Session-based login needs CSRF protection. The CSRF pipes (`EnsureCsrfTokenPipe`,
`VerifyCsrfTokenPipe`, `VerifyOriginPipe`) sit in the same junctions as the session
pipes, and [CSRF](/frontend/csrf) covers both the backend pipes and the frontend token
handling.

## See also

- [Authorization](./authorization): what the current user may do, from permissions to
  per-record policies.
- [Routing & Junctions](./routing): composing the session pipes once.
- [CSRF](/frontend/csrf): the token pipes that run beside the session pipes.
