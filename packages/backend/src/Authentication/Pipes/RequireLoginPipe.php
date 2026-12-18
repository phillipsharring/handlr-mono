<?php

declare(strict_types=1);

namespace Handlr\Authentication\Pipes;

use Handlr\Api\ErrorCode;
use Handlr\Api\Presenter;
use Handlr\Authentication\CurrentUser;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Pipes\Pipe;

class RequireLoginPipe implements Pipe
{
    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly Presenter $presenter = new Presenter(),
    ) {}

    public function handle(Request $request, Response $response, array $args, callable $next): Response
    {
        if (!$this->currentUser->isAuthenticated()) {
            // All API routes should return JSON 401, never redirect
            // (Redirects break HTMX and cause layout issues)
            return $response->withStatus(Response::HTTP_UNAUTHORIZED)
                ->withJson($this->presenter->error('Please log in.', ErrorCode::Unauthenticated));
        }

        return $next($request, $response, $args);
    }
}
