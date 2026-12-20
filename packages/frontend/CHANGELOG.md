# Changelog

## 0.23.0

Lockstep bump. No functional changes to `handlr-frontend` this release.

## 0.22.0

### Changed (breaking)

- **Importing the barrel does nothing by itself.** It was documented as side-effect
  free, but importing `@phillipsharring/handlr-frontend` added listeners from the
  pagination, table-sort, navigation, auth-state, modal, confirm-dialog, image-preview
  and hooks modules, replaced `window.fetch` (CSRF), and requested `/api/auth/me`. Each
  of those now waits for an init function: `initCsrf()`, `initNavigation()`,
  `initAuthState()`, `initModal()`, `initConfirmDialog()`, `initImagePreview()`,
  `initHooks()`, and `wirePagination()` / `wireTableSort()` (which `initPagination()` /
  `initTableSort()` call for you). All are idempotent and exported from the barrel.
  `./init` calls them all, CSRF first, so **an app that imports `./init` needs no
  change.** An app that relied on the barrel alone calls the ones it needs.
  `openGlobalModal()`, `HandlrConfirm.open()` and the `on*()` hooks wire what they need
  on first use. A new test walks every module the barrel reaches and fails on any
  import-time side effect (the shared `window.htmx` instance is the one allowed).
- **`data-search-endpoint` has no `/api/series` default.** Without it, search uses the
  target's own `hx-get` (minus its query string), and warns if there's none. **To
  upgrade:** a search input that relied on the old default sets
  `data-search-endpoint="/api/series"`.
- **`data-sortable-key` defaults to `items`** (was `locations`). **To upgrade:** a
  sortable that relied on the old default sets `data-sortable-key="locations"`.
- **`data-refresh-click` is gone.** It was an older name for `data-refresh-target`.
  **To upgrade:** rename it.

### Added

- **Attribute Reference** in the docs: every `data-*` attribute the runtime reads, in
  one list.

## 0.21.0

### Added

- **`ErrorCode` and `readError()`** (from the barrel, no side effects). `ErrorCode`
  mirrors the backend's error codes; `readError(xhr | body | json)` returns
  `{ code, message }` from an error response, or `null`.

### Fixed

- **A 403 that isn't a CSRF failure no longer says "Session expired".** The 401/403
  interceptor showed "Session expired, please try again" for every 403, so a policy or
  permission denial told the user to retry something that would never work. Now only
  `CSRF_TOKEN_MISMATCH` gets that toast; any other 403 shows the response's message as
  an error. A 403 with no code (an older backend) keeps the old behavior.
- **`HandlrConfirm` reads `message` first** for a failed request's toast, matching the
  backend's error shape.

### Changed

- **`llms.txt` now ships in the npm package**, so a coding agent working in an installed
  app can read it from `node_modules/@phillipsharring/handlr-frontend/llms.txt`. It was missing
  from the `files` list.

## 0.20.2

Lockstep bump. No functional changes to `handlr-frontend` this release.

## 0.20.1

Lockstep bump. No functional changes to `handlr-frontend` this release.

## 0.20.0

Lockstep bump. No functional changes to `handlr-frontend` this release; the README links the docs at https://handlr.dev.

## 0.19.0

Lockstep bump. No functional changes to `@phillipsharring/handlr-frontend` this release.

## 0.18.0

Lockstep bump. No functional changes to `@phillipsharring/handlr-frontend` this release.

## 0.17.2

### Security

- **handlebars floor raised to `^4.7.10`** (was `^4.7.0`). Releases before 4.7.10 carry a
  critical advisory; the new floor keeps a stale lockfile from resolving one. The app
  skeleton's own `handlebars` pin moves to `^4.7.10` too.

## 0.16.0

### Added

- **`setAdminDeniedRedirect(path)`** (`core/auth-state.js`, exported from the barrel) —
  set where an authenticated-but-unauthorized user is sent when they hit an admin route
  without the required permission. Pairs with `registerAdminPermissionPrefixes()`.

### Changed

- **The admin-permission-denied redirect is no longer hardcoded to `/game/`.** It now
  defaults to `/` and is configurable via `setAdminDeniedRedirect()`. **Behavior change:**
  an app that relied on the old `/game/` default must call
  `setAdminDeniedRedirect('/game/')` to preserve it.

## 0.12.0 – 0.15.1

Lockstep releases, co-versioned with the framework. No functional changes to
`@phillipsharring/handlr-frontend` in this range — version bumps only.

## 0.11.0

Declarative HTMX behavior layer (ADR 0003) — fills the gaps HTMX leaves (click
actions, post-response branching, logout) so pages stop hand-rolling
`document.addEventListener`. **Purely additive** — existing inline scripts keep
working unchanged.

### Added

- **Event delegation core** (`core/delegation.js`) — one delegated body-level
  listener per event type (boosted-nav-safe, no listener accumulation). Exports
  `onClick(selector, fn)`, `onHtmx(eventType, selector, fn)` (matches the requesting
  `detail.elt`), and the generic `onEvent(eventType, selector, fn)`.
- **Named action registry** (`core/actions.js`) — `data-action="name"` runs the
  handler registered under `name`. Exports `registerAction` / `onAction`, `getAction`,
  `hasAction`, `runAction`, `initActions`. Built-in actions: **`toggle`** (`data-toggle="#sel"`
  or `data-action="toggle" data-target="#sel"`) and **`copy`** (copies `data-copy`/text,
  fires `handlr:copied`; supersedes `initCopyIdHandler`). The registry is framework-internal
  — not on `window.App`.
- **Form-response branching** (`core/form-response.js`) — `data-on-success` /
  `data-on-error` on the requesting element decide the post-response UI. Verbs:
  `redirect` (→ `meta.redirect`, fallback `data-redirect-url`), `reveal:#sel` (hide the
  form, reveal the target), `toast:Message`, `action:name`. Imperative escape hatches
  `onFormSuccess` / `onFormError` hand back eagerly-parsed JSON (`(data, form, xhr)`).
- **Auth-flow preset** (`core/auth-flows.js`) — built-in **`logout`** action (GET the
  logout endpoint, then hard-navigate home; best-effort, `preventDefault`s) + `initAuthFlows`.
  Login/signup/forgot/reset need no new code — they use `data-on-success="redirect"` /
  `reveal:#sel`.
- `./init` now wires all of the above via `initActions()`, `initFormResponses()`, and
  `initAuthFlows()`. All new modules are **side-effect-free on import** (they attach
  listeners only when their `initX()` runs) — usable à la carte, and the barrel stays clean.

## 0.2.9

### Fixed
- `checkAdminPermissions()` (auth-state.js): registered admin prefixes ending in `/` failed to match when the URL was the prefix root without its trailing slash (e.g. `/admin` for prefix `/admin/`). The opacity gate on `<main id="app">` was never cleared, leaving the page area transparent on the index URL. Pathname is now normalized with a trailing slash before the `startsWith` check.

## 0.2.8 addendum

### Handlr Build
- Build mechanics now live in @phillipsharring/handlr-build  - separate package, no impact on runtime

## 0.2.0

### Added
- **Lifecycle hooks**  - central hook registry for app and page scripts to register callbacks at key points in the page lifecycle. Avoids scattered `htmx:afterSwap` listeners across pages.
  - `onAfterSwap(fn)`  - runs after `#app` is swapped via boosted nav
  - `onAfterSettle(fn)`  - runs after HTMX settle phase (hx-trigger wired up on new elements)
  - `onPageLoad(fn)`  - runs on DOMContentLoaded (full page load only)
  - `onHistoryRestore(fn)`  - runs on browser back/forward (history cache restore)
- Hooks are registered via the barrel export (`import { onAfterSwap } from '@phillipsharring/handlr-frontend'`) or via the app namespace (`App.hooks.onAfterSwap(fn)`).
- `hooks.js` is auto-loaded via `init.js`  - no additional imports needed.

## 0.1.0

Initial release. Nothing changed, except everything.
