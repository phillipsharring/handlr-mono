<?php

declare(strict_types=1);

namespace App\Auth;

use Handlr\Core\Cookies;
use Handlr\Core\Request;
use Handlr\Core\Response;

/**
 * The remember-me cookie: read from the request, set and cleared on the response.
 *
 * Flags (HttpOnly, SameSite=Lax, Secure outside local/testing) come from the
 * framework's Cookies, which also sets them on the session cookie. Only pipes
 * use this; handlers never see HTTP (tests/Feature/HandlerBoundaryTest.php).
 * The token's server side is RememberTokens.
 */
final class AuthCookies
{
    public const string REMEMBER = 'remember_token';
    public const int REMEMBER_DAYS = 30;

    public function __construct(private readonly Cookies $cookies) {}

    public function rememberToken(Request $request): ?string
    {
        return $request->cookie(self::REMEMBER);
    }

    public function withRememberToken(Response $response, string $token): Response
    {
        return $response->withCookie(
            $this->cookies->make(self::REMEMBER, $token, expires: time() + self::REMEMBER_DAYS * 86400)
        );
    }

    public function withoutRememberToken(Response $response): Response
    {
        return $response->withCookie($this->cookies->forget(self::REMEMBER));
    }
}
