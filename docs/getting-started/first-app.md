# Your First App

This builds one feature, a list of widgets, all the way from the database to a page in
the browser. Every step here runs as written. It assumes you've scaffolded an app (see
[Installation](./installation)):

```bash
composer create-project phillipsharring/handlr-app my-app
```

## Anatomy of a scaffolded app

```
backend/
├── app/
│   ├── config.php
│   └── routes.php
├── bootstrap.php
├── migrations/
├── seeds/
├── tests/
└── public/

frontend/
├── content/pages/
├── content/layouts/
└── src/
```

| Path | What it's for |
|---|---|
| `backend/app/` | your code, one folder per feature |
| `backend/app/config.php` | app config, including the list of service providers |
| `backend/app/routes.php` | the junctions: shared pipe stacks that routes attach to |
| `backend/bootstrap.php` | loads `.env` and config, builds the container |
| `backend/migrations/` | the database schema |
| `backend/seeds/` | starter data: two users, `admin@example.com` and `user@example.com` |
| `backend/tests/` | Pest tests |
| `backend/public/` | the web entry point |
| `frontend/content/pages/` | one HTML file per page |
| `frontend/content/layouts/` | page shells: `base` and `admin` |
| `frontend/src/` | the JavaScript entry |

## 0. Point it at a database

`create-project` made `backend/.env` for you. Fill in your database settings:

```bash
# backend/.env
DB_DSN="mysql:host=127.0.0.1;port=3306;dbname=my_app;charset=utf8mb4"
DB_USER="my_app"
DB_PASSWORD="..."
```

Then create the skeleton's tables (users, sessions, roles and so on):

```bash
cd backend
composer run migrate
```

## 1. Generate the pieces

The [makers](/backend/cli) write the starting files for you. Run them from `backend/`:

```bash
composer run make:record Widgets/WidgetRecord
composer run make:table Widgets/Widgets -- --record=WidgetRecord
composer run make:migration CreateWidgetsTable
composer run make:scaffold Widgets/ListWidgets
composer run make:seed widgets
```

That's a record (one widget), a table (loads and saves widgets), a migration (the
`widgets` table), a scaffold (an input, a handler, a pipe, and a test for listing
widgets), and a seed file for some starter widgets:

```
app/Widgets/WidgetRecord.php
app/Widgets/WidgetsTable.php
app/Widgets/ListWidgets/ListWidgetsInput.php
app/Widgets/ListWidgets/ListWidgetsHandler.php
app/Widgets/ListWidgets/ListWidgetsPipe.php
migrations/<timestamp>_create_widgets_table.php
seeds/widgets.php
tests/Unit/Widgets/ListWidgets/ListWidgetsTest.php
```

## 2. Fill them in

**The migration** already creates `widgets` with an id and timestamps. Add a `name`:

```php
// migrations/<timestamp>_create_widgets_table.php
CREATE TABLE IF NOT EXISTS `widgets` (
    `id` BINARY(16) NOT NULL PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
)
```

**The record** lists each column you added as an `@property` line in its docblock:

```php
// app/Widgets/WidgetRecord.php
/**
 * @property string $name
 */
class WidgetRecord extends Record
{
    protected bool $useUuid = true;
    // ...
}
```

Only the docblock, not a real `public string $name;`. The values live inside the base
`Record`, and a real property would hide them: reading it throws, and a value you set on
it never gets saved. See [Database](/backend/database#record).

**The seed** adds three widgets:

```php
// seeds/widgets.php
use App\Widgets\WidgetsTable;

return [
    WidgetsTable::class => [
        ['name' => 'Sprocket'],
        ['name' => 'Gizmo'],
        ['name' => 'Doohickey'],
    ],
];
```

`composer run seed` runs the files in `seeds/` in filename order. The skeleton's are
numbered (`001_users.php`, `002_roles_permissions.php`) because roles need users first;
`widgets.php` doesn't depend on anything, so it needs no number and simply runs last.

Create the table and load the starter data:

```bash
composer run migrate
composer run seed
```

**The handler** is where the work happens. Ask for the table in the constructor, and
return the widgets:

```php
// app/Widgets/ListWidgets/ListWidgetsHandler.php
class ListWidgetsHandler implements Handler
{
    public function __construct(
        private WidgetsTable $widgets,
        private HandlerResult $result,
    ) {}

    public function handle(array|HandlerInput $input): ?HandlerResult
    {
        $widgets = $this->widgets->findWhere([], [], [['name', 'ASC']]);

        return $this->result->ok(array_map(fn ($widget) => $widget->toArray(), $widgets));
    }
}
```

(Add `use App\Widgets\WidgetsTable;` at the top.) The pipe that `make:scaffold`
generated already does the rest: it builds the input, calls this handler, and turns the
result into JSON. You don't need to change it.

## 3. Add the route

A **service provider** plugs a feature into the app. Create one for widgets:

```php
// app/Widgets/WidgetsServiceProvider.php
<?php

declare(strict_types=1);

namespace App\Widgets;

use App\Widgets\ListWidgets\ListWidgetsPipe;
use Handlr\Core\Routes\Router;
use Handlr\Core\ServiceProvider;

class WidgetsServiceProvider extends ServiceProvider
{
    public function routes(Router $router): void
    {
        $router->intoJunction('api.basic')
            ->group('/widgets')
                ->get('', [ListWidgetsPipe::class])
            ->end();
    }
}
```

`api.basic` is one of the [junctions](/backend/routing#junctions) declared in
`app/routes.php`: it's under `/api`, with no login required, so this route is
`GET /api/widgets`. Then turn the feature on by adding the provider to the list in
`app/config.php`:

```php
'providers' => [
    App\Auth\AuthServiceProvider::class,
    App\Profile\ProfileServiceProvider::class,
    App\Widgets\WidgetsServiceProvider::class,
],
```

## 4. Add the page

```html
<!-- frontend/content/pages/widgets.html -->
<layout name="base" title="Widgets" />

<div class="max-w-lg mx-auto">
    <h1 class="text-xl font-bold">Widgets</h1>

    <ul hx-get="/api/widgets" hx-trigger="load"
        hx-target="this" hx-select="unset" hx-swap="innerHTML"
        handlebars-array-template="widget-tpl"></ul>
</div>

<template id="widget-tpl">
    {{#each data}}
        <li data-id="{{id}}">{{name}}</li>
    {{/each}}
</template>
```

When the page loads, HTMX asks `/api/widgets` for the list, and the `<template>`
renders the JSON it gets back (see [HTMX Patterns](/frontend/htmx)).

## 5. Run it

Two terminals:

```bash
# the API, on http://localhost:8000
cd backend && composer run dev

# the site, on http://localhost:5173
cd frontend && npm run dev
```

Open http://localhost:5173/widgets and you'll see Doohickey, Gizmo and Sprocket. The frontend's dev
server passes `/api` requests through to the backend, so the page and the API share one
address.

## 6. Run the tests

Two tests need to know about what you just built.

**The scaffolded test** still builds the handler the old way, with only a
`HandlerResult`, so it fails now that the handler also asks for a table. Replace the
whole file with a test that hands the handler a stand-in table:

```php
<?php
// tests/Unit/Widgets/ListWidgets/ListWidgetsTest.php

declare(strict_types=1);

use App\Widgets\ListWidgets\ListWidgetsHandler;
use App\Widgets\ListWidgets\ListWidgetsInput;
use App\Widgets\WidgetRecord;
use App\Widgets\WidgetsTable;
use Handlr\Handlers\HandlerResult;

it('ListWidgets returns the widgets', function () {
    $widgets = $this->createMock(WidgetsTable::class);
    $widgets->method('findWhere')->willReturn([new WidgetRecord(['name' => 'Gizmo'])]);

    $result = (new ListWidgetsHandler($widgets, new HandlerResult()))->handle(new ListWidgetsInput([]));

    expect($result->success)->toBeTrue();
    expect($result->data[0]['name'])->toBe('Gizmo');
});
```

**The route-table test** (`tests/Feature/RoutesTest.php`) checks that the app has
exactly the routes it expects, so a new route fails it until you add it to the list.
That's on purpose: no route sneaks in unnoticed. Add the two classes to the `use`
lines at the top of the file:

```php
use App\Widgets\ListWidgets\ListWidgetsPipe;
use App\Widgets\WidgetsServiceProvider;
```

Without them, PHP reads `ListWidgetsPipe::class` as the bare string `'ListWidgetsPipe'`,
and the test fails comparing it to `App\Widgets\ListWidgets\ListWidgetsPipe`. Then add a
line to `EXPECTED_API_ROUTES`:

```php
['GET', '/api/widgets', [...STACK_BASIC, ListWidgetsPipe::class], WidgetsServiceProvider::class],
```

Then:

```bash
# from backend/
composer run test
```

## 7. Lock it down

Right now anyone can see the widgets. To require a login, move the route to the
`api.authed` junction:

```php
$router->intoJunction('api.authed')
```

and tell the page to wait until the user is known:

```html
<ul hx-get="/api/widgets" hx-trigger="auth-load"
    hx-target="this" hx-select="unset" hx-swap="innerHTML"
    handlebars-array-template="widget-tpl" data-requires-auth></ul>
```

`data-requires-auth` with `hx-trigger="auth-load"` holds the request until the frontend
knows someone is logged in ([Auth State](/frontend/auth-state)). Logged out, the API now
answers 401. Log in at http://localhost:5173/login as `user@example.com`, password
`password` (one of the two users `composer run seed` created), and the list is back.

In the route-table test, change `STACK_BASIC` to `STACK_AUTHED` on your widgets line.

## Where to go next

- [Authorization](/backend/authorization): make `/widgets/{id}` load the widget and
  check the user may see it, before the handler runs.
- [Validation](/backend/validation): validate the input for creating a widget.
- [Declarative Behavior](/frontend/declarative): handle form results with attributes.
