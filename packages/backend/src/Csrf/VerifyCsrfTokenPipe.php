<?php

namespace Handlr\Csrf;

use Handlr\Api\ErrorCode;
use Handlr\Api\Presenter;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Pipes\Pipe;

class VerifyCsrfTokenPipe implements Pipe
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];
    private const HEADER = 'X-CSRF-Token';

    public function __construct(
        private readonly CsrfService $csrf,
        private readonly Presenter $presenter = new Presenter(),
    ) {}

    public function handle(Request $request, Response $response, array $args, callable $next): Response
    {
        if (in_array($request->getMethod(), self::SAFE_METHODS, true)) {
            return $next($request, $response, $args);
        }

        $token = $request->getHeader(self::HEADER);

        if (!$this->csrf->validateToken($token)) {
            return $response->withStatus(Response::HTTP_FORBIDDEN)
                ->withJson($this->presenter->error(
                    'Your session expired. Please try again.',
                    ErrorCode::CsrfTokenMismatch,
                ));
        }

        $response = $next($request, $response, $args);

        $this->csrf->rotateToken();

        return $response;
    }
}
