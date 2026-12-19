# Attribute Reference

Every `data-*` attribute handlr-frontend reads, in one place. Each section links to the
page that explains it in more depth.

**Wired by** says what has to run for the attribute to work:

- **`./init`**: works as soon as the app imports `@phillipsharring/handlr-frontend/init`
  (the skeleton does).
- **a function name**, like `initPagination()`: needed only for things `./init`
  doesn't cover, or if you skip `./init` (see [Runtime](./runtime#the-two-entry-points)).

## Actions and toggles

See [Declarative Behavior](./declarative#named-actions-data-action).

| Attribute | Goes on | What it does | Wired by |
|---|---|---|---|
| `data-action="name"` | any clickable element | runs the action registered under `name` with `registerAction()` | `./init` |
| `data-toggle="#sel"` | any clickable element | shorthand for the `toggle` action: toggles the `hidden` class on `#sel` and flips `aria-expanded` | `./init` |
| `data-target="#sel"` | a `data-action="toggle"` element | what `toggle` shows and hides (`data-toggle` can carry it instead) | `./init` |
| `data-copy="text"` | a `data-action="copy"` element | the text to copy; without it, the element's own text. Fires `handlr:copied` | `./init` |
| `data-id="…"` | an action element | not read by the framework itself; the conventional place for the record id your action handler reads | |

Built-in action names: `toggle`, `copy`, `logout`, and the pagination ones below.

## Form responses

See [Declarative Behavior](./declarative#form-responses-data-on-success-data-on-error)
and [HTMX Patterns](./htmx#inline-form-errors).

| Attribute | Goes on | What it does | Wired by |
|---|---|---|---|
| `data-on-success="verb"` | the element making the request (usually a form) | after a 2xx: `redirect`, `reveal:#sel`, `toast:Message`, or `action:name` | `./init` |
| `data-on-error="verb"` | same | the same verbs, after anything but a 2xx | `./init` |
| `data-redirect-url="/path"` | same | where `redirect` goes when the response has no `meta.redirect`. On a `logout` element: where to go after logging out (default `/`) | `./init` |
| `data-form-errors="inline"` | a form | a `422` with an `errors` map shows each message next to its field instead of a toast; a plain error message shows in a banner on the form | `./init` |

## Modal forms

Only for requests made from **inside the global modal**. After a 2xx the modal closes,
then these run. See [Modals & Toasts](./ui#modal-forms-openformmodal).

| Attribute | Goes on | What it does | Wired by |
|---|---|---|---|
| `data-refresh-target="#sel"` | the form, or the element that made the request | fires an HTMX `refresh` trigger on `#sel` (give it `hx-trigger="load, refresh"`) | `./init` |
| `data-refresh-event="name"` | the form, or the element that made the request | dispatches a `name` event on `document.body` (listen with `hx-trigger="name from:body"`) | `./init` |
| `data-success-redirect="/path"` | the form | redirect after success. `meta.redirect` in the response wins. On any page except `/`, `/login` and `/signup` it reloads the current page instead | `./init` |
| `data-modal-close` | a button or the backdrop | closes the modal. In takeover mode only buttons close it, not the backdrop | `./init` |

## Confirm dialog

Put `data-confirm` on a button and describe the dialog with the rest. Every other
`data-*` key on the button (`data-id`, `data-status`, …) becomes the request payload, with
`"true"`, `"false"` and whole numbers converted. See
[Modals & Toasts](./ui#confirm-dialog-handlrconfirm).

| Attribute | What it does |
|---|---|
| `data-confirm` | opens a confirm dialog on click instead of the default action |
| `data-confirm-message="…"` | the question. `{count}` is replaced with the progress count |
| `data-confirm-subtext="…"` | smaller text under the question |
| `data-confirm-confirm-text="…"` | the confirm button's label (default `Confirm`) |
| `data-confirm-cancel-text="…"` | the cancel button's label (default `Cancel`) |
| `data-confirm-request-method="delete"` | with `data-confirm-request-url`, sends the request on confirm |
| `data-confirm-request-url="/api/…"` | the URL for that request |
| `data-confirm-refresh-target="#sel"` | fires `refresh` on `#sel` after the request succeeds |
| `data-confirm-event="name"` | dispatches `name` after confirming (or after the request, if there is one) |
| `data-confirm-spinner="Working…"` | replaces the dialog with a spinner and this text while the request runs |
| `data-confirm-checkbox-label="…"` | adds a checkbox to the dialog |
| `data-confirm-checkbox-key="force"` | when the checkbox is ticked, adds `force: true` (this key) to the payload |
| `data-confirm-progress-url="/api/…/count"` | batch mode: fetches a count first, then repeats the request and shows a progress bar |
| `data-confirm-progress-label="…"` | the progress bar's heading (default `Processing...`) |
| `data-confirm-progress-item-label="…"` | the word after the count, as in "3 of 10 *processed*" (the default) |

All of these are wired by `./init`.

## Authentication and permissions

See [Auth State](./auth-state#auth-gated-ui).

| Attribute | Goes on | What it does | Wired by |
|---|---|---|---|
| `data-auth-login` | the login link | starts hidden; shown when nobody is logged in | `./init` |
| `data-auth-logout` | the logout link | starts hidden; shown when someone is logged in | `./init` |
| `data-show-if-auth` | any element | shown when someone is logged in | `./init` |
| `data-hide-if-auth` | any element | shown when nobody is logged in | `./init` |
| `data-requires-auth` | an element that loads its own data | once someone is logged in, fires `auth-load` on it, once. Pair with `hx-trigger="auth-load"` | `./init` |
| `data-requires-permission="perm"` | any element | shown only if the user holds `perm` (display only: the backend still checks) | `./init` |
| `data-header-widget` | an element outside `#app` | gets a `refresh` trigger after each `#app` swap, so it stays current | `./init` |
| `data-logout-url="/api/…"` | a `data-action="logout"` element | the logout endpoint (default `/api/auth/logout`) | `./init` |

## Lists: pagination, sorting, search

See [HTMX Patterns](./htmx#a-collection).

| Attribute | Goes on | What it does | Wired by |
|---|---|---|---|
| `data-pagination-param="page"` | the element that loads the list | the query param for the page number; `initPagination(root)` reads the current page from the URL into its `hx-vals` (call it on load and after swaps, as the skeleton's `app.js` does) | `initPagination()` |
| `data-pagination-target="#sel"` | the `handlebars-array-template` element | where to render the pagination controls from the response's `meta` | client-side templates |
| `data-pagination-template="id"` | same | the `<template>` id for those controls | client-side templates |
| `data-pagination-source="#sel"` | same, and the rendered prev/next buttons | which element to reload when the page changes | client-side templates |
| `data-page="N"` | a `paginate-prev` / `paginate-next` button | the page that button goes to | `./init` |
| `data-last-page="N"` | a `paginate-goto` form | the highest page the "go to page" input accepts | `./init` |
| `data-sort="column"` | a `<th>` | click to sort by `column`, toggling asc/desc; kept in the URL as `?sort=&dir=` | `./init` |
| `data-search-target="#sel"` | a text `<input>` | as you type (debounced), reloads `#sel` with `?search=` (or `?id=` for a UUID) and resets to page 1 | `./init` |
| `data-search-endpoint="/api/…"` | same | the URL to search. Without it, the target's own `hx-get` (minus its query) | `./init` |

The pagination buttons use `data-action="paginate-prev"`, `"paginate-next"` and
`"paginate-goto"`; the default pagination template renders them for you.

## Drag-and-drop ordering

Uses SortableJS. Rows need a `.drag-handle` to grab.

| Attribute | Goes on | What it does | Wired by |
|---|---|---|---|
| `data-sortable` | a `<tbody>` (or other row container) | makes its rows draggable. Turns off while a search is active | `./init` |
| `data-sortable-endpoint="/api/…"` | same | after a drop, `PATCH`es the new order here | `./init` |
| `data-sortable-key="items"` | same | the payload key: `{ "items": [{ "id", "sort_order" }] }` (default `items`) | `./init` |
| `data-id="…"` | each `<tr>` | the row's id in that payload | `./init` |
| `data-sort-order="N"` | each `<tr>` | the row's current position; updated after a drop | `./init` |
| `data-sort-order-display` | an element inside the row | its text is updated to the new position | `./init` |

## Navigation

See [Runtime](./runtime#boosted-navigation).

| Attribute | Goes on | What it does | Wired by |
|---|---|---|---|
| `data-layout="name"` | `<main id="app">` | boosted navigation does a full page load when the next page's layout name differs | `./init` |
| `data-nav` | a link | gets `active-nav` and `underline` when its `href` is the current page | `./init` |
| `data-nav-match="/prefix/"` | a `data-nav` link | also active for any page under this prefix | `./init` |
| `data-nav-section="/prefix/"` | a link (section tab) | active for any page under this prefix | `./init` |
| `data-subnav="/prefix/"` | a sub-navigation block | shown only on pages under this prefix, hidden elsewhere | `./init` |

## UI extras

| Attribute | Goes on | What it does | Wired by |
|---|---|---|---|
| `data-toast-close` | a button in the toast | closes the toast | `./init` |
| `data-image-preview` | a link or button | opens `data-image-src` in the global modal | `./init` |
| `data-image-src="url"` | same | the image to show | `./init` |
| `data-image-alt="…"` | same | its alt text | `./init` |
| `data-click-burst` | any element | a burst animation on click | `initClickBurst()` |
| `data-click-burst-color="255, 200, 50"` | same | RGB values, comma separated (default gold) | `initClickBurst()` |
| `data-click-burst-opacity="0.5"` | same | peak opacity, 0 to 1 | `initClickBurst()` |
| `data-click-burst-duration="500"` | same | milliseconds | `initClickBurst()` |
| `data-click-burst-start-size="20"` | same | starting size in px | `initClickBurst()` |
| `data-click-burst-end-size="80"` | same | final size in px | `initClickBurst()` |
| `data-copy-value="…"` | a `.copy-id-btn` button | older copy button: copies this value and swaps `.copy-icon` for `.check-icon`. Prefer `data-action="copy"` | `initCopyIdHandler()` |

## Set by Handlr, not by you

These show up in the DOM, but the framework writes them. Don't author them; they're
listed so you know what they are when you see them.

| Attribute | What it is |
|---|---|
| `data-confirm-ok`, `data-confirm-cancel`, `data-confirm-checkbox` | the confirm dialog's own buttons and checkbox |
| `data-progress-container`, `data-progress-text` | the confirm dialog's progress bar |
| `data-login-prompt` | the login link put into `#app` when a 401 opens the login modal |
| `data-ta-index` | an option in a `createTypeahead()` dropdown |
| `data-table-sorts` | the response's `meta.table_sorts`, stashed on the list element |
| `data-sort-init` | marks a `<tbody>` whose sort params are already applied |

## Not `data-*`, but also Handlr's

| Attribute | What it does |
|---|---|
| `handlebars-template="id"` | renders a JSON response through the `<template id="id">` (one object). See [HTMX Patterns](./htmx#a-single-object) |
| `handlebars-array-template="id"` | the same for a list (`data` array plus `meta`). See [HTMX Patterns](./htmx#a-collection) |
| `hb-file`, `hb-name` | build time, on `<component>`: which template file to use. See [Build](./build) |
| `id="app"`, `id="global-modal"`, `id="global-toast-content"`, `id="user-menu-username"` | element ids the runtime looks for; the skeleton's layout has them |
