<?php

declare(strict_types=1);

namespace Handlr\Authentication\Pipes;

use Handlr\Authentication\CurrentUser;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Pipes\Pipe;
use Handlr\Session\SessionInterface;

class LoadCurrentUserPipe implements Pipe
{
    public function __construct(
        private readonly CurrentUser $currentUser,
        private readonly SessionInterface $session
    ) {}

    public function handle(Request $request, Response $response, array $args, callable $next): Response
    {
        $userId = $this->session->get('user_id');

        if (is_string($userId) && $userId !== '') {
            $this->currentUser->setUserId($userId);
        }

        return $next($request, $response, $args);
    }
}
