# Installation

## Requirements

- **PHP 8.4+** with PDO MySQL.
- **MySQL 8** (or compatible).
- **Node 18+** for the frontend build.
- **Composer** and **npm**.

## Scaffold a full app

The fastest path is the app skeleton — it sets up both halves (a PHP backend and a
Vite frontend) in one repo:

```bash
composer create-project phillipsharring/handlr-app my-project
```

A `post-create-project-cmd` runs `npm install` in the frontend half, so one command
sets up both sides. The result is two sibling directories:

```
my-project/
├── backend/
└── frontend/
```

| Path | What it's for |
|---|---|
| `backend/` | the Handlr PHP app: `app/`, `bootstrap.php`, config, migrations, `public/` |
| `frontend/` | the Vite app: `content/`, `src/`, `site.config.js`, `vite.config.js` |

The two are **siblings, not coupled by a package** — the frontend talks to the backend
over HTTP, which is what lets a Tailwind `@source` in the frontend scan the backend's
views for a straight-HTMX app.

## Add to an existing project

Each half installs on its own. The usual first step for each:

### Backend: a JSON endpoint

```bash
composer require phillipsharring/handlr-backend
```

The Kernel expects a `bootstrap.php` and an `app/routes.php` in your app root; copy
both from [handlr-app](https://github.com/phillipsharring/handlr-app) and trim to taste.
Then one route and one pipe:

```php
// app/routes.php
use App\PingPipe;

$router->get('/api/ping', [PingPipe::class]);
```

```php
// app/PingPipe.php
namespace App;

use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Pipes\Pipe;

final class PingPipe implements Pipe
{
    public function handle(
        Request $request,
        Response $response,
        array $args,
        callable $next,
    ): Response {
        return $response->withJson(['pong' => true]);
    }
}
```

The front controller is the skeleton's
[`public/index.php`](https://github.com/phillipsharring/handlr-app/blob/main/backend/public/index.php):
build a `Router` and `Kernel`, dispatch the request from `RequestFactory`, send the response.

### Frontend: HTMX in an existing Vite app

```bash
npm install @phillipsharring/handlr-frontend
# peer deps
npm install htmx.org handlebars sortablejs
```

```js
// src/main.js
import '@phillipsharring/handlr-frontend/init';
```

```html
<body hx-ext="json-enc, client-side-templates" hx-boost="true" hx-select="#app">
  <main id="app">…</main>
</body>
```

That wires CSRF, boosted navigation, auth state and the declarative layer. See
[Runtime](/frontend/runtime).

### Build tooling: a static site (no runtime)

```bash
npm install -D @phillipsharring/handlr-build
```

```js
// vite.config.js
import { handlrBuild } from '@phillipsharring/handlr-build/vite';
import siteConfig from './site.config.js';

export default defineConfig({ plugins: [handlrBuild({ siteConfig })] });
```

```json
{ "scripts": { "dev": "vite", "build": "vite build && handlr-build-pages" } }
```

Pages go in `content/pages/`. The full config (root, manifest, outDir) is in
[Build](/frontend/build).

## Environment

Backend config comes from `backend/.env` (loaded via `vlucas/phpdotenv`) plus
`backend/app/config.php`. `create-project` makes `backend/.env` for you from
`backend/.env.example`; at minimum, fill in the database settings:

```bash
# backend/.env
DB_DSN="mysql:host=127.0.0.1;port=3306;dbname=my_project"
DB_USER="root"
DB_PASSWORD=""
```

> [!NOTE] Env precedence
> `Dotenv::safeLoad()` does **not** override variables already present in the
> environment. So real environment variables (e.g. a Docker Compose `environment:`
> block) win over `.env`. Keep that in mind when a value seems to ignore your `.env`.

## First run

Everything is driven by composer/npm scripts — there is no `handlr` binary.

```bash
# backend — create the schema, then serve the API
cd backend
# run the next migration batch (composer run fresh = migrate:fresh + seed:fresh)
composer run migrate

# optional: two users to log in as, admin@example.com and user@example.com (password: password)
composer run seed

# PHP server on http://localhost:8000
composer run dev

# frontend — dev server with live-baked pages (in a second terminal)
cd frontend
# Vite on http://localhost:5173, proxies /api to :8000
npm run dev
```

The frontend dev server ([handlr-build](/frontend/build)'s Vite plugin) renders pages
on the fly and proxies `/api` to the backend, so the two halves run side by side. See
[CLI & Makers](/backend/cli) for the full command list.

## If the install stops

> [!WARNING] "roave/security-advisories ... conflicts with php"
> The skeleton includes `roave/security-advisories`, a package whose only job is to
> refuse to install next to anything with a known security hole. If the message names
> `php` itself, **your PHP version has a published security advisory**, and the version
> range in the message shows the fix (`>=8.6,<8.6.1` means "upgrade to 8.6.1"). Upgrade
> PHP (`brew upgrade php` on a Mac with Homebrew), delete the half-created app folder,
> and run `composer create-project` again.

## Next

- [Your First App](./first-app) — build an endpoint and a page end to end.
- [Backend Overview](/backend/) · [Frontend Overview](/frontend/).
