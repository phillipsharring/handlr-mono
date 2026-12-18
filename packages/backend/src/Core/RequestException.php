<?php

declare(strict_types=1);

namespace Handlr\Core;

use BackedEnum;
use Handlr\Api\ErrorCode;
use InvalidArgumentException;
use Throwable;

/**
 * Exception for HTTP request errors with an associated status code.
 *
 * Thrown when request processing fails (e.g., invalid JSON body, missing
 * required parameters). The status code is used to generate the HTTP response.
 *
 * @example Throw for invalid JSON:
 *     throw new RequestException('Invalid JSON body', Response::HTTP_BAD_REQUEST);
 *
 * @example Throw for missing resource:
 *     throw new RequestException('User not found', Response::HTTP_NOT_FOUND);
 *
 * @example Catch and convert to response:
 *     try {
 *         $data = $request->getParsedBody();
 *     } catch (RequestException $e) {
 *         return $response->withJson(
 *             $presenter->error($e->getMessage(), $e->getErrorCode()),
 *             $e->getStatusCode(),
 *         );
 *     }
 *
 * @example Throw with your own error code:
 *     throw new RequestException('Card declined', 402, errorCode: BillingError::CardDeclined);
 */
class RequestException extends InvalidArgumentException
{
    /**
     * @param string $message Error message describing the request problem
     * @param int $statusCode HTTP status code for the response (default: 400 Bad Request)
     * @param Throwable|null $previous Previous exception for chaining
     * @param BackedEnum|string|null $errorCode Machine-readable code; null picks one from the status
     */
    public function __construct(
        string $message,
        private readonly int $statusCode = Response::HTTP_BAD_REQUEST,
        ?Throwable $previous = null,
        private readonly BackedEnum|string|null $errorCode = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The machine-readable code for the response's `code` field.
     *
     * The one given to the constructor, or else one that fits the HTTP status.
     */
    public function getErrorCode(): BackedEnum|string
    {
        return $this->errorCode ?? match (true) {
            $this->statusCode === Response::HTTP_BAD_REQUEST => ErrorCode::BadRequest,
            $this->statusCode === Response::HTTP_UNAUTHORIZED => ErrorCode::Unauthenticated,
            $this->statusCode === Response::HTTP_FORBIDDEN => ErrorCode::Forbidden,
            $this->statusCode === Response::HTTP_NOT_FOUND => ErrorCode::NotFound,
            $this->statusCode === Response::HTTP_UNPROCESSABLE_ENTITY => ErrorCode::ValidationFailed,
            $this->statusCode >= 500 => ErrorCode::ServerError,
            default => ErrorCode::Error,
        };
    }

    /**
     * Get the HTTP status code for this error.
     *
     * @return int HTTP status code (e.g., 400, 404, 422)
     */
    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}
