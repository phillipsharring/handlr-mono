<?php

declare(strict_types=1);

namespace App\Auth;

use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Database\DatabaseException;
use Handlr\Pipes\Pipe;
use Handlr\Session\SessionInterface;

/**
 * Signs a returning browser in from its remember-me cookie.
 */
class RememberMePipe implements Pipe
{
    public function __construct(
        private readonly RememberTokens $rememberTokens,
        private readonly SessionInterface $session,
        private readonly AuthCookies $authCookies,
    ) {}

    /**
     * @throws DatabaseException
     */
    public function handle(Request $request, Response $response, array $args, callable $next): Response
    {
        if ($this->session->get('user_id')) {
            return $next($request, $response, $args);
        }

        $token = $this->authCookies->rememberToken();
        if ($token === null) {
            return $next($request, $response, $args);
        }

        $user = $this->rememberTokens->userFor($token);
        if ($user === null) {
            // Unknown, stale or blocked: drop the cookie so it stops trying.
            $this->authCookies->clearRememberToken();
            return $next($request, $response, $args);
        }

        $this->session->regenerate();
        $this->session->set('user_id', $user->id);

        return $next($request, $response, $args);
    }
}
