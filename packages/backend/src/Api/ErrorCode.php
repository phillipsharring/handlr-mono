<?php

declare(strict_types=1);

namespace Handlr\Api;

/**
 * The machine-readable `code` on every error response.
 *
 * The message is for people and can change; the code is the contract the
 * frontend branches on. The frontend has the same list in
 * `core/error-codes.js` (a test keeps the two in sync).
 *
 * Apps with their own codes pass their own string-backed enum (or a plain
 * string) to {@see Presenter::error()}; this enum is only the framework's set.
 */
enum ErrorCode: string
{
    /** Something failed and nothing more specific applies. The default. */
    case Error = 'ERROR';

    /** The request itself was malformed (bad JSON body, missing parameter). */
    case BadRequest = 'BAD_REQUEST';

    /** Input failed its validation rules; the response carries an `errors` map. */
    case ValidationFailed = 'VALIDATION_FAILED';

    /** Nobody is logged in. */
    case Unauthenticated = 'UNAUTHENTICATED';

    /** The CSRF token was missing, invalid, or expired. Retrying with the fresh token works. */
    case CsrfTokenMismatch = 'CSRF_TOKEN_MISMATCH';

    /** A state-changing request came from another origin. */
    case OriginRejected = 'ORIGIN_REJECTED';

    /** A 403 with no more specific reason. */
    case Forbidden = 'FORBIDDEN';

    /** The user lacks a permission the route requires. */
    case PermissionDenied = 'PERMISSION_DENIED';

    /** A policy denied this action on this record. */
    case PolicyDenied = 'POLICY_DENIED';

    /** No such route or record. */
    case NotFound = 'NOT_FOUND';

    /** A precondition failed: the action can't happen right now. */
    case PreconditionFailed = 'PRECONDITION_FAILED';

    /** An unexpected server-side failure. */
    case ServerError = 'SERVER_ERROR';
}
