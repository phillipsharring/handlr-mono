<?php

declare(strict_types=1);

namespace Handlr\Pipes;

use Handlr\Api\ErrorCode;
use Handlr\Api\Presenter;
use Handlr\Config\Environment;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Core\RequestException;
use Handlr\Log\Logger;
use Throwable;

/**
 * Global error handling pipe.
 *
 * Wraps the entire request pipeline in a try/catch and turns exceptions into
 * the standard error envelope (`status`, `code`, `message`). Should be the
 * first global pipe (outermost layer).
 *
 * ## Exception handling
 *
 * - **RequestException** (and subclasses like `RecordNotFound`, `PolicyDenied`):
 *   rendered at its status with its message and error code.
 *
 *   ```json
 *   {"status": "error", "code": "POLICY_DENIED", "message": "Only the owner may delete."}
 *   ```
 *
 * - **Anything else**: logged, then rendered as a 500 with a generic message.
 *   The exception's own message can hold SQL, paths, or other internals, so it
 *   never reaches the client unless debug is on:
 *
 *   ```json
 *   {"status": "error", "code": "SERVER_ERROR", "message": "Something bad happened."}
 *   ```
 *
 * ## Debug details
 *
 * When {@see Environment::isDebug()} is true (`app.debug` on AND `app.env` is
 * not `production`), a 500 also carries the real message and a `debug` block
 * with the exception class, file, line, and trace. In production it never
 * does, even with `APP_DEBUG=true`.
 *
 * ## Throwing errors from handlers
 *
 * ```php
 * throw new RequestException('User not found', 404);                  // code NOT_FOUND
 * throw new RequestException('Card declined', 402, errorCode: 'CARD_DECLINED');
 * ```
 */
class ErrorPipe implements Pipe
{
    public const string GENERIC_MESSAGE = 'Something bad happened.';

    /**
     * @param Logger $log Logger for recording uncaught exceptions
     * @param Presenter $presenter Builds the error envelope
     * @param Environment $environment Decides whether debug details may be shown
     */
    public function __construct(
        private Logger $log,
        private Presenter $presenter,
        private Environment $environment,
    ) {}

    /**
     * Handle the request, catching any exceptions from downstream pipes.
     *
     * @param Request  $request  The incoming HTTP request
     * @param Response $response The response object to build upon
     * @param array    $args     Route parameters
     * @param callable $next     The next pipe in the chain
     *
     * @return Response Error response if an exception was caught, otherwise the normal response
     */
    public function handle(Request $request, Response $response, array $args, callable $next): Response
    {
        try {
            return $next($request, $response, $args);
        } catch (RequestException $e) {
            return $response->withJson(
                $this->presenter->error($e->getMessage(), $e->getErrorCode()),
                $e->getStatusCode(),
            );
        } catch (Throwable $e) {
            $this->log->error("Uncaught exception: {class}: {message}", [
                'class' => get_class($e),
                'message' => $e->getMessage(),
            ]);
            $this->log->debug($e->getTraceAsString());

            if (!$this->environment->isDebug()) {
                return $response->withJson(
                    $this->presenter->error(self::GENERIC_MESSAGE, ErrorCode::ServerError),
                    Response::HTTP_SERVER_ERROR,
                );
            }

            $body = $this->presenter->error($e->getMessage(), ErrorCode::ServerError);
            $body['debug'] = [
                'exception' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => explode("\n", $e->getTraceAsString()),
            ];

            return $response->withJson($body, Response::HTTP_SERVER_ERROR);
        }
    }
}
