// ---------------------------
// Handlr Framework initialization (side effects)
// ---------------------------
// Import this module to turn on the whole runtime: CSRF headers, boosted
// navigation, auth-gated UI, form error handling, search, drag-and-drop
// sorting, pagination, table sorting, the modal, the confirm dialog, image
// preview, lifecycle hooks, and the declarative data-* layer.
//
// Everything the barrel (`@phillipsharring/handlr-frontend`) exports is free of
// side effects; the init functions below are what wire them up. Each one is
// idempotent, so calling one yourself as well does no harm.
//
// Order matters: CSRF first, so the fetch interceptor is in place before
// anything requests the API.

import { initCsrf } from './core/csrf.js';
import './core/boosted-nav.js';
import { initNavigation } from './core/navigation.js';
import { wirePagination } from './core/pagination.js';
import { wireTableSort } from './core/table-sort.js';
import { initModal } from './ui/modal.js';
import { initConfirmDialog } from './ui/confirm-dialog.js';
import { initImagePreview } from './ui/image-preview.js';
import { initAuthState } from './core/auth-state.js';
import './core/forms.js';
import './core/search.js';
import './core/sortable.js';
import { initHooks } from './hooks.js';

// Declarative behavior layer (ADR 0003): data-action / data-toggle and
// data-on-success / data-on-error.
import { initActions } from './core/actions.js';
import { initFormResponses } from './core/form-response.js';
import { initAuthFlows } from './core/auth-flows.js';

initCsrf();
initNavigation();
wirePagination();
wireTableSort();
initModal();
initConfirmDialog();
initImagePreview();
initAuthState();
initHooks();

initActions();
initFormResponses();
initAuthFlows(); // registers the `logout` action (auth is part of the default batteries)
