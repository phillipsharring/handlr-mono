<?php

declare(strict_types=1);

namespace App\Auth\Logout;

use App\Auth\AuthCookies;
use Handlr\Api\Presenter;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Pipes\Pipe;
use Handlr\Session\SessionInterface;

class GetLogout implements Pipe
{
    public function __construct(
        private readonly LogoutHandler $handler,
        private readonly Presenter $presenter,
        private readonly SessionInterface $session,
        private readonly AuthCookies $authCookies,
    ) {}

    public function handle(Request $request, Response $response, array $args, callable $next): Response
    {
        $this->handler->handle(new LogoutInput(['user_id' => $this->session->get('user_id')]));

        $this->session->regenerate();
        $this->session->destroy();

        return $this->authCookies->withoutRememberToken($response)
            ->withStatus(Response::HTTP_OK)
            ->withJson($this->presenter->success('Logged out.'));
    }
}
