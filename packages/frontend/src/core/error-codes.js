// ---------------------------
// Error codes
// ---------------------------
// Every error response from a Handlr backend carries a machine-readable `code`
// next to its human `message`:
//
//     { "status": "error", "code": "POLICY_DENIED", "message": "..." }
//
// Branch on the code, show the message. This list mirrors the backend's
// Handlr\Api\ErrorCode enum (a test keeps them in sync). Apps can send their
// own codes too; anything not listed here is still a plain string.
// No side effects: safe to import from the barrel.

export const ErrorCode = Object.freeze({
    ERROR: 'ERROR',
    BAD_REQUEST: 'BAD_REQUEST',
    VALIDATION_FAILED: 'VALIDATION_FAILED',
    UNAUTHENTICATED: 'UNAUTHENTICATED',
    CSRF_TOKEN_MISMATCH: 'CSRF_TOKEN_MISMATCH',
    ORIGIN_REJECTED: 'ORIGIN_REJECTED',
    FORBIDDEN: 'FORBIDDEN',
    PERMISSION_DENIED: 'PERMISSION_DENIED',
    POLICY_DENIED: 'POLICY_DENIED',
    NOT_FOUND: 'NOT_FOUND',
    PRECONDITION_FAILED: 'PRECONDITION_FAILED',
    SERVER_ERROR: 'SERVER_ERROR',
});

/**
 * Read the error body from an XHR, a fetch-parsed object, or a JSON string.
 * Returns `{ code, message }` (either may be null) or null when there's no
 * JSON error body to read.
 *
 * @param {XMLHttpRequest|object|string|null|undefined} source
 * @returns {{ code: string|null, message: string|null }|null}
 */
export function readError(source) {
    let data = source;

    if (typeof source === 'string' || typeof source?.responseText === 'string') {
        const text = typeof source === 'string' ? source : source.responseText;
        try {
            data = JSON.parse(text);
        } catch {
            return null;
        }
    }

    if (!data || typeof data !== 'object') return null;

    const code = typeof data.code === 'string' ? data.code : null;
    const message = typeof data.message === 'string' ? data.message : null;

    if (code === null && message === null) return null;

    return { code, message };
}
