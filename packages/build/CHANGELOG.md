# Changelog

## 0.23.0

Lockstep bump. No functional changes to `handlr-build` this release.

## 0.21.0

### Changed

- **`llms.txt` now ships in the npm package**, so a coding agent working in an installed
  app can read it from `node_modules/@phillipsharring/handlr-build/llms.txt`. It was missing
  from the `files` list.

## 0.20.2

Lockstep bump. No functional changes to `handlr-build` this release.

## 0.20.1

Lockstep bump. No functional changes to `handlr-build` this release.

## 0.20.0

Lockstep bump. No functional changes to `handlr-build` this release; the README links the docs at https://handlr.dev.

## 0.19.0

### Added

- **Build-time syntax highlighting.** With `highlight: true` in `site.config.js`
  and the optional `shiki` package installed, `<code-file src="…" lang="php" />`
  comes out highlighted, and the new built-in `<code-highlight lang="…">` does
  the same for inline code. Colors are CSS variables (Shiki's css-variables
  theme), so each site sets its own palette. Output is spans only. No client
  JavaScript. Without `highlight`, nothing changes.
- `<code-file>` with no `lang` guesses the language from the file name; `lang="text"`
  turns highlighting off for one file. `langForFile()` is exported.

## 0.18.0

### Added

- **`<code-file src="…" />`** includes a file's contents in a page at build time,
  HTML-escaped, read from the new `siteConfig.codeRoot`. One tested copy of example
  code instead of a pasted one. Optional `lines="3-8"`. Works inside components
  (`<code-file src="[[example]]" />`). The dev server watches `codeRoot` and reloads
  on change. A missing root or file, or a path outside the root, fails the build.
- `renderPage()` takes an optional `root` (the project root, for resolving
  `codeRoot`); `buildPages()` and the dev plugin pass theirs.

### Changed

- **Breaking: the template overrides are `hb-file=` and `hb-name=`.** They were
  `file=` and `name=`, which the build read on every tag and stripped from the
  output, so no component could have a `file` or `name` prop of its own. Any
  attribute starting with `hb-` is now the build's; every other name is an
  ordinary prop. Rename `<component file="…">` to `<component hb-file="…">` and
  `<component name="…">` to `<component hb-name="…">`; the old forms on
  `<component>` fail with an error that says so. The app skeleton is updated.

### Fixed

- **A tag nested inside one whose name is its prefix no longer breaks the build.**
  Finding a tag's closing tag counted every `<name…` as another opening, so
  `<project-facts>` inside `<project>` threw "Unclosed <project> tag". An
  opening now has to be the name followed by whitespace, `/` or `>`.

## 0.17.1

### Fixed

- **`minify` no longer strips the `[[gitSha]]` stamp.** `[[gitSha]]` renders as an HTML
  comment (`<!-- 37627d2 -->`), and `removeComments` threw it away, so a minified site
  lost its deployed version. The default `ignoreCustomComments` now keeps any comment
  that is nothing but a 7–40 character hex hash, alongside html-minifier-terser's own
  two defaults. The pattern is exported as `GIT_SHA_COMMENT`. Overriding
  `minify: { ignoreCustomComments }` replaces the whole list, so include it there if you
  override.

## 0.16.1

### Added

- **Dev-server 404 handling.** When a navigation matches no page, the dev server now
  serves the app's own `content/pages/404.html` (so dev matches prod), or — if there is
  none — a self-contained dev page that *teaches the fix*: add a `404.html`, and wire the
  host for production (CloudFront: custom error responses for 403 **and** 404 →
  `/404/index.html`, since S3 returns 403 for a missing object under OAC). Only real page
  navigations (`Sec-Fetch-Mode: navigate`) are intercepted, so `/api` proxying, fetches,
  HMR, and asset requests still fall through. Previously an unmatched route fell through
  to a bare response.

### Changed

- **404 always bakes to `dist/404.html`.** With `flatRoutes` off, `404.html` previously
  baked to `dist/404/index.html`; it now always emits the conventional flat
  `dist/404.html` so a host's error document can point at `/404.html` regardless of
  `flatRoutes` (the `flatRoutes` keep-list already treated 404 as extensionful).
  **Behavior change:** if your host's error page points at `/404/index.html`, switch it
  to `/404.html`.

## 0.16.0

Lockstep bump. No functional changes to `@phillipsharring/handlr-build` this release.

## 0.7.0 – 0.15.1

`handlr-build` became the monorepo's lockstep version source when the repos merged
(ADR 0001), so from 0.7.0 it co-versions with the framework. No functional build changes
in this range beyond version bumps and minor packaging/doc fixes — see git history.

## 0.6.1

### Docs

- Clarify that `devCss` must include Vite's `?direct` query (e.g. `/styles/style.css?direct`). Without it Vite serves a processed CSS module as `text/javascript`, which the browser refuses as a stylesheet — so the link silently does nothing and the FOUC remains. No code change; the plugin already passes the value through verbatim (so `public/`/CDN URLs without `?direct` keep working).

## 0.6.0

Dev stylesheet link (no more FOUC).

### Added

- `handlrBuild({ devCss })` (also settable as `devCss` in `site.config.js`) -- dev-only URL of the source stylesheet, e.g. `/styles/style.css`. When set, dev pages render a real render-blocking `<link rel="stylesheet">` instead of relying on JS-injected CSS, eliminating the flash of unstyled content on load and navigation. Vite still hot-reloads the linked stylesheet, so HMR is unaffected. The production build ignores it (it uses the hashed CSS from the manifest). Defaults to unset — unchanged behavior.

## 0.5.0

Browser-safe module runtime.

### Fixed

- `@phillipsharring/handlr-build/modules` no longer pulls Node-only code into app browser bundles. `modules.mjs` previously co-located the runtime helper `initModules()` with the build-time `resolveModuleDirs()`, which does `import { existsSync } from 'node:fs'`. Any app whose browser entry imported `initModules` (e.g. to init a module like handlr-module-landing) failed its production `rollup` build with `"existsSync" is not exported by "__vite-browser-external"`. The runtime side is now free of `node:` imports, and a test guards against regressions.

### Changed (breaking)

- **`resolveModuleDirs()` moved** from `@phillipsharring/handlr-build/modules` to a new build-only subpath `@phillipsharring/handlr-build/module-dirs`. It touches the filesystem, so it no longer ships alongside the browser-safe runtime. It is still re-exported from the package root (`@phillipsharring/handlr-build`).
  - **Migration:** in your build script / `vite.config.js`, change
    `import { resolveModuleDirs } from '@phillipsharring/handlr-build/modules'`
    to `import { resolveModuleDirs } from '@phillipsharring/handlr-build/module-dirs'`.
  - `@phillipsharring/handlr-build/modules` still exports the browser-safe `initModules`, `configure`, and `moduleRoot` — those imports are unchanged.

## 0.4.0

Dist shape options.

### Added

- `buildPages({ flatRoutes: true })` -- emit extensionless sibling files (`dist/about`) instead of directory-style `dist/about/index.html`, for hosts that serve abstract URLs (`/about`, not `/about/`). Replaces the per-site `scripts/flatten-dist.mjs` post-processor that consumers were copying around.
  - **Configured once in `site.config.js`** via a `flatRoutes` field. The `handlr-build-pages` CLI forwards it to the build, and `handlrBuild({ siteConfig })` falls back to the same field, so dev and prod read one source of truth. The explicit `flatRoutes` option on `buildPages()`/`handlrBuild()` still overrides.
  - Root stays `dist/index.html`; the `404` page is kept as `dist/404.html` by default.
  - Override the keep-list with route keys: `flatRoutes: { keepExtension: ['404', 'errors/offline'] }`. The list replaces the default.
  - Nested-route conflicts (a `/blog/` page flattening to `dist/blog` while a `/blog/post/` page needs `dist/blog/` to be a directory) are a hard error naming both source files — same conflict semantics as the cross-root duplicate-route check.
  - The `handlrBuild()` Vite plugin accepts the same option. Dev serving is unchanged (it already resolves `/about` without redirects); the option only runs the matching nested-route conflict check so `vite dev` fails like `npm run build`.
  - Default `flatRoutes: false` — no behavior change.
- `buildPages({ minify: true })` -- minify each baked page via the optional `html-minifier-terser` peer dependency.
  - Also configured via a `minify` field in `site.config.js`, forwarded by the `handlr-build-pages` CLI (same centralized pattern as `flatRoutes`).
  - `true` uses sensible defaults (`removeAttributeQuotes`, `collapseWhitespace`, `removeComments`, `removeRedundantAttributes`, `removeScriptTypeAttributes`, `removeTagWhitespace`); pass an object to override individual options (merged onto the defaults).
  - `html-minifier-terser` is declared as an optional peer dependency — loaded lazily only when minify is on. If it's requested but missing, the build throws a clear install hint before rendering any page.
  - Build-only: `vite dev` always serves unminified HTML. Default `minify: false` — no behavior change.
- README gains a **Hosting** section covering `Content-Type` tagging for extensionless objects on S3.

### Fixed

- `buildPages()` now deletes `dist/.vite/manifest.json` (and the `.vite/` dir if empty) after baking asset hashes into the pages. Previously the build-internal manifest was left in `dist/` and a naive `aws s3 sync dist/` shipped it to the public bucket. No-ops when the manifest isn't present (e.g. `buildPages()` called without a preceding `vite build`). Consumers no longer need `--exclude '.vite/*'` on their sync.

## 0.3.6

### Fixed

- HTML compiler: tolerate whitespace before `>` in component end tags. The HTML5 spec allows `</tag\s*>`, and Prettier emits the `</tag\n>` form when wrapping long attribute lists on inline elements. Previously the literal `indexOf('</tag>')` lookup missed those and threw `Unclosed <tag> tag`. `findMatchingCloseForTag` now returns `{ start, end }` instead of a bare index so callers don't have to assume the close tag length.

## 0.3.5

### Fixed

- Vite dev plugin: 301-redirect directory-style URLs missing their trailing slash (e.g. `/admin` → `/admin/`) when the resolved page is an `index.html`. Without this, the URL bar would show the slash-less form, which breaks downstream consumers that match on path prefixes (e.g. `path.startsWith('/admin/')`) and also diverges from prod CloudFront behavior. Query strings are preserved.

## 0.3.4

### Added

- `[[moduleAdminNav]]` layout placeholder -- generates admin nav links from modules that declare `adminNav` in their defaults. Respects `configure(mod, { adminNav: false })` to disable. Outputs `<a data-nav-section>` elements matching the existing admin nav pattern.

## 0.3.3

### Added

- `moduleRoot(importMetaUrl)` -- resolves a module's root directory from `import.meta.url` using the URL standard. Works in both Node and browser contexts without Node-only imports. Modules use this instead of `node:url` + `node:path` boilerplate.

## 0.3.2

### Added

- `initModules(modules)` -- iterates the modules array from `site.config.js` and calls `init()` on each module object that provides one. Apps call this once from their entry JS.

## 0.3.1

### Fixed

- `resolveModuleDirs()` no longer throws when a module's `pagesDir` or `componentsDir` doesn't exist on disk. This happens when npm skips empty directories during publish. The dir is silently skipped instead.

## 0.3.0

Module system.

### Added

- `configure(mod, overrides)` -- shallow-merges site-specific config onto a module's defaults. Modules registered without `configure()` use their own defaults.
- `resolveModuleDirs(rootDir, modules)` -- resolves an array of module entries into `pagesDirs` and `componentsDirs` for handlr-build. Accepts both module objects (from npm packages, self-resolving via `import.meta.url`) and legacy strings (local directory names under `modules/`).
- New export path: `@phillipsharring/handlr-build/modules` for the module utilities.

### How it works

Modules are plain objects with `name`, `pagesDir`, `componentsDir`, `defaults`, `config`, and `init()`. They self-resolve their own filesystem paths, so the build system just reads what the module declares rather than guessing paths by convention. This enables modules distributed as npm packages.

```js
// site.config.js
import { landing } from '@phillipsharring/handlr-module-landing';
import { configure } from '@phillipsharring/handlr-build/modules';

export default {
    modules: [
        landing,                                // uses defaults
        configure(landing, { adminNav: false }), // overridden
    ],
};
```

## 0.2.1

### Fixed

- Component templates are now trimmed of surrounding whitespace before substitution. The trailing newline that every editor (and POSIX) adds to text files was bleeding into the page after inline components, so `<lnk>here</lnk>,` rendered as `here ,` instead of `here,`. Block-level components were unaffected because the surrounding block context was already collapsing the whitespace.

## 0.2.0

Multi-root page discovery for frontend modules.

### Added

- `buildPages({ pagesDirs })` and `handlrBuild({ pagesDirs })` accept an array of page directories. Files from all roots are merged and routed by their relative path within their own root, so a module's `modules/blog/pages/posts/index.html` produces `/posts/` exactly the way `content/pages/posts/index.html` would.
- `componentsDirs` option exposed alongside the existing back-compat `componentsDir`. Internally `renderPage()` already supported arrays  - this just plumbs the option through `buildPages()` and the dev plugin.
- Test suite (`npm test`, runs on `node:test`) covering multi-root walking, conflict detection, ordering, and back-compat.

### Changed

- Cross-root route conflicts are now a **hard error** in both `buildPages()` and the dev plugin (was: warn + skip in `buildPages()`, undefined behavior in dev). Error messages name both source files. Mirrors the route conflict semantics in `handlr-framework` v0.5.

### Back-compat

- `pagesDir` (singular) and `componentsDir` (singular) still work. If both the singular and plural form are provided, the plural wins.

## 0.1.0

Initial release. Extracted from `handlr-app-skeleton`'s `scripts/` directory and `vite.config.js` plugin block.

### Exports

- `renderPage(...)`  - single-page HTML compiler with custom-tag expansion, layout resolution, `<page-head>` extraction, and `[[prop]]`/`[[#if]]`/`[[slot]]` interpolation
- `buildPages({ root, siteConfig, ... })`  - bake every page under `content/pages/` to `dist/<route>/index.html`
- `handlrBuild({ siteConfig })` from `@phillipsharring/handlr-build/vite`  - Vite dev middleware that renders pages on the fly during `vite dev`
- `handlr-build-pages` bin  - CLI shim around `buildPages()` for use in `package.json` scripts

### API notes

- `renderPage`'s `componentsDir` parameter accepts **either a string or an array of strings**. The compiler tries each directory in order when resolving a custom tag, enabling future module systems to contribute partials from multiple roots without breaking single-root callers.
