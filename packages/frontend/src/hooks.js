// ---------------------------
// Lifecycle Hooks
// ---------------------------
// Central hook registry for app and page scripts to register callbacks
// that fire at key points in the page lifecycle. Avoids direct
// htmx:afterSwap / DOMContentLoaded listeners scattered across pages.
//
// Usage from app code:
//   import { onAfterSwap } from '@phillipsharring/handlr-frontend';
//   onAfterSwap(function(target) { initMyWidget(target); });
//
// Usage from inline page scripts:
//   App.hooks.onAfterSwap(function(target) { ... });

const hooks = {
    afterSwap: [],
    afterSettle: [],
    pageLoad: [],
    historyRestore: [],
};

// null until the DOMContentLoaded listener runs; until then, ask the document.
var pageLoaded = null;

function isPageLoaded() {
    return pageLoaded ?? document.readyState !== 'loading';
}

/** Register a callback that runs after #app is swapped via boosted nav. */
export function onAfterSwap(fn) {
    initHooks();
    hooks.afterSwap.push(fn);
}

/** Register a callback that runs after HTMX settle phase (hx-trigger wired up). */
export function onAfterSettle(fn) {
    initHooks();
    hooks.afterSettle.push(fn);
}

/** Register a callback that runs on DOMContentLoaded (full page load only).
 *  If DOMContentLoaded already fired, runs immediately. */
export function onPageLoad(fn) {
    initHooks();
    hooks.pageLoad.push(fn);
    if (isPageLoaded()) fn(document);
}

/** Register a callback that runs on browser back/forward (history restore). */
export function onHistoryRestore(fn) {
    initHooks();
    hooks.historyRestore.push(fn);
}

// ── Wire up the actual event listeners (one each, calls all registered hooks) ──

let hooksWired = false;

/**
 * Attach the one listener per lifecycle event that runs the registered hooks.
 * Idempotent. Each on*() call wires it on first use, and `./init` calls it too.
 */
export function initHooks() {
    if (hooksWired) return;
    hooksWired = true;

    document.body.addEventListener('htmx:afterSwap', function(e) {
        var target = e.detail?.target;
        if (target && target.id === 'app') {
            hooks.afterSwap.forEach(function(fn) { fn(target); });
        }
    });

    document.body.addEventListener('htmx:afterSettle', function(e) {
        var target = e.detail?.target;
        if (target && target.id === 'app') {
            hooks.afterSettle.forEach(function(fn) { fn(target); });
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        pageLoaded = true;
        hooks.pageLoad.forEach(function(fn) { fn(document); });
    });

    document.body.addEventListener('htmx:historyRestore', function() {
        hooks.historyRestore.forEach(function(fn) { fn(); });
    });
}
