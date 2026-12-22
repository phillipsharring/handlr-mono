# ADR 0006: Accounts and sign-in move into a module (`handlr-module-auth`)

- **Status:** Accepted 2026-12-20 (proposed 2026-12-19; step 1 shipped in 0.24.0)
- **Date:** 2026-12-19
- **Deciders:** Phillip Harrington (with Claude)
- **Relates to:** `0001-combine-graspr-and-handlr.md` (the monorepo and lockstep
  versions), `0005-explicit-session-id-transport.md` (how the session cookie is read and
  written; this ADR's cookie work has to fit it). The service-provider and junction
  system the module plugs into is described in the root `CLAUDE.md` and on the
  [Service Providers](/backend/service-providers) page.

---

## Context

Every Handlr app gets its accounts code by copying it. `handlr-app` (the skeleton) ships
signup, login, logout, remember-me, forgot and reset password, email verification and
profile changes as ordinary app code under `app/Auth`, `app/Profile` and `app/Users`,
plus eight migrations (`sessions`, `users`, `roles`, `role_user`, `permissions`,
`permission_role`, `password_reset_tokens`, `email_verification_tokens`) and six
frontend pages plus a login modal. `composer create-project` copies all of it, and from
that moment each app owns a fork.

A fork means every fix is applied by hand, once per app. Three examples from December
2026 alone:

- **Remember-me tokens were stored raw.** reuselists, streamtostory and task-queue had
  fixed it (they store the SHA-256). The skeleton, bingo, paper-doll, nextwar and
  binder-quest had not. Found while doing something else.
- **The cookie Secure flag came from `$_SERVER['HTTPS']`,** which is never "on" behind
  CloudFront, so production cookies went out without Secure. Same split: fixed in three
  apps, not in the skeleton or the other four.
- **Handlers touched the session and cookies** (the "handlers stay below HTTP" rule).
  Fixing it meant the same edit in the skeleton and seven apps, by script, with per-app
  surprises (streamtostory's anonymous-stream listener read a cookie).

The copies have also drifted apart. Features were built in one app and hand-carried to
some of the others, never reaching the skeleton:

| Feature | reuselists | streamtostory | task-queue | binder-quest | bingo, paper-doll, nextwar | skeleton |
|---|---|---|---|---|---|---|
| Hashed remember-me tokens | yes | yes | yes | no | no | no |
| Login throttle (`login_failures`) | yes | yes | yes | no | no | no |
| Turnstile on signup | yes | yes | yes | no | no | no |
| `ClientIp` (CloudFront-aware) | yes | yes | yes | no | no | no |
| Revocable verification tokens | yes | yes | yes | no | no | no |
| Gmail dot-padding check | `DotPaddedGmail` | `DotPaddedGmail` | `DottedGmailAddress` | no | no | no |
| Users and roles admin | yes | yes | no | yes | no | no |
| DB-backed test harness | yes | no | no | no | no | no |

The skeleton, the thing new apps start from, is the *least* complete of them all.

The tool we have for this is "scan every app and make surgical changes". It finds the
drift but doesn't remove it, and it gets more expensive with every app.

### What decides where code lives

The question for any piece is: **when we fix it, do we want to fix it once, for
everyone?** If yes, apps must *depend on* it, not copy it. A dependency is fixed by a
version bump; a copy is fixed by hand in every app.

Accounts and sign-in pass that test easily. They're security-sensitive, nearly
identical across apps, and every difference between apps so far has been an accident,
not a choice.

They are not framework code, though. Handlr's framework doesn't pick your users table
or your signup rules, and an app that authenticates some other way (an API with only
bearer tokens, a static site, an internal tool behind SSO) shouldn't carry them.
That's the case modules were made for: opt-in batteries, versioned and installed like a
dependency, plugged in through a service provider and junctions.

## Decision

Split what the skeleton holds today three ways.

### 1. The framework (`handlr-backend`) gets the HTTP and test plumbing

Things with no app opinions in them, which the module (and any app) needs:

- **Cookies on `Request` and `Response`.** `Request::cookie(string $name): ?string`;
  `Response::withCookie(Cookie $cookie)` and `withoutCookie(string $name)`, written as
  `Set-Cookie` headers when the response is sent. A `Cookie` value object whose `secure`
  defaults from `Environment` (on everywhere but `local` and `testing`), `httpOnly` and
  `SameSite=Lax` by default. After this, `$_COOKIE` is read in one place (building the
  `Request`) and `setcookie()` is called in one place (sending the `Response`).
- **`Request::clientIp()`**, using a trusted-proxy setting (`app.trusted_proxies`, or
  "trust the last N hops") instead of each app's `ClientIp::get()`.
- **Session cookie flags** (HttpOnly, SameSite, Secure by environment) set where the
  framework starts the session, so `AuthCookies::configureSession()` stops being per-app
  code. This has to agree with ADR 0005's transport, which already owns reading and
  writing the session id.
- **A testing kit:** `Handlr\Testing\TestCase` that boots the app's container, wraps each
  test in a transaction, binds an in-memory session, and offers `request()`, `runPipe()`,
  `statusOf()` and `json()`. reuselists' `tests/TestCase.php` and `ArraySession` are the
  starting point. The skeleton and the module both build on it, so "the skeleton has no
  DB-backed tests" stops being true.
- **Migration helpers that make "add it if it's missing" easy.** `BaseMigration` has
  `tableExists()`, `columnExists()` and `indexExists()` (the last one threw on every
  call until 2026-12-19: it bound the table name as a parameter). Add small helpers on
  top, along the lines of `ensureColumn($table, $column, $definition)` and
  `ensureIndex(...)`, so an idempotent migration reads as plainly as a normal one.
- **No statics left in this area.** `Loader::load()` becomes an injected `Loader`; the
  bootstrap's memoizing `static $app` becomes an object (and `handlr_app()` becomes
  `handlrApp()`, with the old name accepted by the framework scripts for one release).

### 2. A module, `handlr-module-auth`, owns accounts and sign-in

Same shape as `landing` and `ab`: one repo, published to Packagist
(`phillipsharring/handlr-module-auth`, namespace `Handlr\Module\Auth`) and npm
(`@phillipsharring/handlr-module-auth`), with a service provider, migrations, pages and
components.

**It contains**

- Signup, login, logout, remember-me, forgot and reset password, email verification,
  and profile changes (email, password, username, name).
- `RememberTokens` (hashed), `AuthCookies` (now a cookie *policy* that builds `Cookie`
  objects; pipes put them on the response), the login throttle, revocable verification
  tokens, blocking (`blocked_at`, `CheckBlockedPipe`, refusing sign-in),
  `RememberMePipe`, `GetAuthStatus` and the public-config endpoint.
- Optional checks behind config: Turnstile on signup, disposable-email domains, Gmail
  dot-padding, reserved usernames.
- Migrations that create, or complete, `users`, `sessions`, `roles`, `role_user`, `permissions`,
  `permission_role`, `password_reset_tokens`, `email_verification_tokens`,
  `login_failures`, and the verification-token `revoked_at` column (see _Migrations_).
- Frontend: the login, signup, forgot-password, reset-password, verify-email and
  profile pages, and the login modal component.
- Its own tests, on the framework's testing kit, including `HandlerBoundaryTest`.

**It follows the boundary rule from the start.** No handler or listener in the module
touches HTTP; pipes do. Handlers return what has to go back out (a new remember-me
token in `meta`, say) and the pipe writes it to the response.

**How an app plugs it in**

```php
// backend/app/config.php
'providers' => [
    Handlr\Module\Auth\AuthServiceProvider::class,
    // ...
],
```

```js
// frontend/site.config.js
import { auth } from '@phillipsharring/handlr-module-auth';
export default { modules: [configure(auth, { turnstile: true })] };
```

Routes go into the junctions the app already declares: signup, login, forgot and reset
into `api.session`; logout, status and profile into `api.authed`. The pipes that sit in
the app's own pipe stack (`RememberMePipe`, `CheckBlockedPipe`) are module classes the
app's `routes.php` names, the same way it names `StartSessionPipe` today.

**How an app customizes it**, from lightest to heaviest:

1. **Config.** Redirect after login and signup, Turnstile and the optional checks,
   throttle limits, token lifetimes. Module defaults via `configDefaults()`; the app's
   config wins.
2. **Events.** `user.signed_up`, `user.logged_in`, `user.logged_out`,
   `user.email_verified`, `user.email_changed`, `user.name_changed`,
   `user.password_changed`. Each carries what a listener needs (streamtostory's
   anonymous-stream token rides on the sign-in events today). Side effects belong
   here: reuselists' tutorial checklist, the verification email.
3. **Extra signup fields.** An app that stores more on the user at signup (reuselists'
   UTM attribution, `signup_ip`, `trial_ends_at`) binds a `SignupAttributes` service that
   returns extra columns for the new row, from the input and the request data the pipe
   passes along. The module's default returns nothing.
4. **Signup rules.** Extra checks (reuselists' disposable-email list, say) are
   `Precondition`s the app adds to `auth.signup.preconditions`. The module's optional
   checks are preconditions too.
5. **Rebinding.** Any module service can be swapped in the container. This is the escape
   hatch, not the plan: if an app needs it, that's a sign the module is missing a hook.

**Users are shared, not owned.** The skeleton ships a barebones `users` table (an id
and timestamps), because a users table is the first thing nearly every app wants,
module or not. The module adds the columns sign-in needs (email, password, username,
name, remember token, `email_verified_at`, `blocked_at`, ...) only where they're
missing (see _Migrations_). Apps keep adding their own columns with their own
migrations, as they do today (`plan_id`, `stripe_customer_id`, `trial_ends_at`), and so
can other modules, like a future users admin. An app
that wants typed access to its extra columns extends `UserRecord` and points
`auth.user_record` at its class, and the module builds records of that class.

**Users admin is a separate module, later.** Listing users, editing them and managing
roles acts on the same tables, but an app can sign people in without it. It exists in
three apps and is a good candidate for the same treatment, as its own module that
depends on this one. Blocking stays in this module, because it's checked at sign-in.

### 3. The skeleton gets thin

`handlr-app` requires the module and keeps only what an app really owns: config,
routes, its domain code, its own migrations, and the barebones `users` table. Starting a new app gets you the
current auth code by version, not by copy, and an app's `app/Auth` folder stops
existing unless it has something genuinely its own in it.

## Migrations: add what's missing, never assume

Every app already has a `users` table and the rest, created by migrations with
different histories (six apps used the skeleton's files; binder-quest's `users` dates
from 2024 and its RBAC tables from 2026-02). So the module's migrations don't assume
anything about what's there:

- **Create a table only if it doesn't exist** (`tableExists()`), in its barebones form.
- **Add each column only if it's missing** (`columnExists()`), and each index only if
  it's missing (`indexExists()`).
- **The module's migrations have their own filenames.** The runner tracks migrations by
  file basename, so in an app that already has the tables, the module's files run once
  and do nothing, or add just the columns that app never had. The app's own old
  migrations stay where they are: they're history, and they've already run.

This makes adopting the module the same command for every app: `composer run migrate`.
No adoption step, no special case for binder-quest. It also means a schema fix is made
once: a new column is a new module migration, and every app gets it on its next
migrate.

**The limit:** "the column exists" isn't "the column is right." If an app's `email` is a
different length or nullability than the module expects, the module won't notice. For
seven apps whose tables mostly came from the same skeleton, a one-time manual check of
each app's `users` against the module's definition is enough. If that check keeps
being needed, the helpers can grow a "compare the definition" step later.

## Rejected alternatives

**Put it in the framework.** Every app, including ones with no users at all, would
carry a users schema and signup flow it can't remove, and the framework would be
choosing app policy (what signup checks, what a user row holds). The framework stays
batteries-free; modules are the batteries.

**Keep it in the skeleton and build better diff tooling.** A `handlr diff` that compares
an app's `app/Auth` against the skeleton at a version would find drift faster, but
every fix would still be made by hand, once per app. It makes the fork cheaper to
inspect, not cheaper to own. `validate-scaffold` keeps doing what it does; it isn't the
answer to this.

**Several small modules** (auth-core, remember-me, throttle, verification). More
packages to version and wire for no real gain today, since every app wants nearly all
of it. If one piece later needs to stand alone, it can be split out then.

**A `module:adopt` command** that checks an app's existing tables and records the
module's migrations as applied. It would exist for one app (binder-quest), and
idempotent migrations make it unnecessary for all of them.

**Copy the code in with a generator** (`make:auth`, Laravel Breeze style). Still a copy
the moment it's generated. Breeze is a good on-ramp; it's the opposite of what's needed
here.

## Consequences

**Good**

- A security fix to sign-in is a module release and a version bump in each app.
- New apps start with the most complete version, not the least.
- Hand-carried features (throttle, Turnstile, hashed tokens, revocable verification)
  become config or come for free.
- The module and the skeleton get real tests through the framework's testing kit.
- The boundary rule (handlers below HTTP) is enforced in one codebase, not seven.

**Costs**

- **The module's hooks are a public API.** Today each app's signup code is its own, so
  changing it breaks nothing anywhere else. Once seven apps depend on the module, its
  config keys, event payloads, `SignupAttributes`, preconditions and
  `auth.user_record` are a contract all seven rely on. Rename an event field and every
  listener that read it breaks on the next upgrade. That's the same property that makes
  a fix reach every app at once (the point); it also makes a careless change reach
  every app at once (the price). So hooks get changed deliberately, with a CHANGELOG
  entry and an upgrade note, the way the framework's are.
- **Customizing gets less direct.** Today an app edits `SignupHandler`. Afterwards it
  uses a hook, and when no hook fits, it either asks for one or rebinds a service.
- **One more package in the release.** The module versions independently with a
  `>=x <1.0.0` framework range, like `landing` and `ab`, and goes through
  `modules/release.sh`.
- **Moving seven apps onto it is real work,** done once. Each app's extras have to be
  re-expressed as hooks, and each app's `users` table checked once against the
  module's definition.
- **A module's pages can't be quietly replaced.** handlr-build fails the build if an
  app page and a module page share a route. It never picks one silently, and that
  should stay. For now an app that wants its own login page resolves the collision by
  hand (delete or rename one side). A per-module, per-page config switch was considered
  and not wanted. See _Open questions_.

## Plan

1. **Framework prerequisites:** cookies on `Request`/`Response`, `Request::clientIp()`
   with trusted proxies, session cookie flags in the framework, the testing kit, and the
   statics (`Loader`, bootstrap object, `handlrApp()`). Released on their own; useful
   before the module exists.
2. **Build the module** from reuselists' auth (the most complete, and tested) merged
   with the skeleton's, on the new framework pieces. Its tests cover every flow at the
   pipe level, not just the handlers.
3. **Skeleton switches to the module** and drops its copies.
4. **Move the apps,** most-tested first: reuselists, then streamtostory and task-queue,
   then bingo, paper-doll and nextwar, then binder-quest (the one that needs
   oldest tables; its migrate is the real test of "add what's missing").
5. **Then decide on admin screens** (users and roles) with what we learned.

### Step 1, as built (0.24)

Done, with these differences from the decision above:

- **Deleting a cookie** is `$response->withCookie($cookies->forget($name))`, not a
  `withoutCookie()`. One method on `Response`; the `Cookies` service owns the flags, so a
  deletion is sent with the same Secure flag the cookie was set with.
- **The proxy setting is a hop count**, `app.trusted_proxy_hops`, not a list of proxy
  addresses. Every app sits behind CloudFront (1 hop), whose edge addresses change.
- **The permission pipes** were the framework's own users of the static container. They
  now get `PermissionService` from the request scope through a new `ResolvesFromScope`,
  so `new RequirePermissionPipe('admin.access')` in `routes.php` still works.
- **`ConfigLoader`** is a new class; a static and an instance method can't share the name
  `load()`, so `Loader::load()` stays as a deprecated shim until 0.25.
- **The kit needed nested transactions**, because apps open their own inside handlers.
  `Db` now uses savepoints past the first level.
- **Found on the way and fixed:** the `unique` and `exists` validation rules never had a
  working database; `CurrentUser` counted an empty id as signed in; a second `Kernel` in
  one process got no routes; the XSRF-TOKEN cookie went out without Secure behind a
  proxy.

### Step 2, as built (handlr-module-auth 0.1.0)

`modules/auth`, 75 tests on the testing kit against MySQL: every flow through its pipes,
a round trip through the real pipe stacks (session, remember-me, CSRF, login), the
handler boundary, and the migrations over an empty database, a barebones `users` and a
0.23 skeleton's schema. Differences from the decision above:

- **Signup checks are validation rules, not `Precondition`s** (`not_disposable`,
  `not_dot_padded_gmail`, `username`, `not_reserved`), found through the provider's
  `namespaces()` (ADR 0007, handlr-backend 0.25). A precondition takes its subject in
  its constructor, so it can't be a service listed in config. Each rule is switched by
  `auth.checks`; `auth.reserved_usernames` adds names. A first version had its own
  `EmailRule` interface beside the validator; ADR 0007 replaced it before release.
- **Switches are maps, not lists** (`'checks' => ['disposable_email' => true]`), because
  config defaults merge lists index by index and an app couldn't shorten one.
- **Two extension points the ADR didn't name:** `AuthStatusExtras` (reuselists puts its
  plan limits on `/api/auth/me`) and `auth.event_cookies` (streamtostory's anonymous
  stream token reaches the sign-in listeners in the event's `context`, and the pipe
  clears the cookie).
- **Verification links are stored hashed**, like reset links. Links mailed before an app
  adopts the module stop working once.
- **Email templates stay in the app** (`auth.views`), so mail keeps each app's look.
- **The `admin` role and `admin.access` permission aren't seeded by the module.** The
  skeleton's seeder keeps doing it, until the users-admin module.
- **Routes keep their old paths** (`GET /api/auth/logout`, `POST
  /api/auth/resend-verification`), so the apps' frontends don't change.

### Step 3, as built (skeleton 0.25.1)

The skeleton requires the module (both halves) and lists its provider; `app/Auth`,
`app/Profile` and its auth pages and components are gone. Differences from the
decision above:

- **The skeleton keeps two migrations:** `sessions` (the framework's session driver
  needs it with or without the module) and `users` with only an id and timestamps. The
  module's migrations add everything else.
- **The admin pages stay in the skeleton**, and so do the seeds for the `admin` role,
  `admin.access` and the two sample users (now through the module's table classes),
  until step 5. `app/Users/BlockUser` stays with them; it was never routed.
- **The framework's seeder built tables with `new`**, so it couldn't seed the module's
  `UsersTable`, which takes its config. Fixed in handlr-backend 0.25.1: the seeder
  builds them with the container.
- **`app.name` and `app.url`** are in the skeleton's config now. The old code fell back
  to `http://localhost:5173` when `app.url` was missing; the module doesn't guess.

## Open questions

- **Replacing a module page, deliberately parked.** handlr-build fails loud on a route
  collision (good), and for now collisions are resolved by hand. One idea is a fixed
  order of precedence (the app's page, then a module's, then the framework's), but it's
  too early to commit to. This is one face of a bigger question that also covers
  migrations and config: where does shared code live, how is it found, and what
  happens when "our code" and "their code" do the same thing? Laravel answers it by
  publishing (copying) files into the app; Handlr's service-provider paths are already
  a better answer for migrations. There may be a principle under it. Not settled by
  this ADR.
- **Restyling without replacing:** can an app restyle the module's pages through
  Tailwind and its layout alone, or will apps end up turning pages off just to change
  how they look?
- **Native clients (ADR 0005), answered 2026-12-20.** ADR 0005's phase 1 is already in
  the framework: `SessionTransport` (`CookieTransport` by default, `HeaderTransport`,
  `ChainSessionTransport`), applied by `StartSessionPipe`. The module only talks to
  `SessionInterface` (`regenerate()`, `set()`, `destroy()`), so its login works over
  either transport with nothing extra. Step 1 didn't settle the transport:
  `CookieTransport` still lets PHP write the session cookie, now with the flags from
  `Cookies`. What's left of 0005 (phase 2: CSRF for a client that isn't ambient) waits
  for a real native client, and doesn't block the module. The remember-me cookie is
  browser-only; a header client just doesn't get one.
- **Roles and permissions tables, answered 2026-12-20.** Nothing in the framework
  knows them. `PermissionService` reads through `PermissionsProviderInterface`, which
  the skeleton binds to its own `UserPermissionsQuery` in `AuthServiceProvider`; the
  four tables (`roles`, `role_user`, `permissions`, `permission_role`) are skeleton
  migrations. Moving the migrations, the query and the binding into the module is
  enough.
