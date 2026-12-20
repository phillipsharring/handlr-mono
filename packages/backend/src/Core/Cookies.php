<?php

declare(strict_types=1);

namespace Handlr\Core;

use Handlr\Config\Environment;

/**
 * Makes cookies with the app's defaults: HttpOnly, SameSite=Lax, path `/`, and
 * Secure everywhere except the `local` and `testing` environments.
 *
 * Secure comes from the environment, not from the request (`$_SERVER['HTTPS']`),
 * because behind a proxy or load balancer that terminates TLS the app sees plain
 * HTTP and would send a production cookie without Secure. An unknown or missing
 * environment counts as production, so this fails closed.
 *
 * Inject it where a pipe sets or clears a cookie:
 *
 *     public function __construct(private readonly Cookies $cookies) {}
 *
 *     $response->withCookie($this->cookies->make('theme', 'dark', expires: time() + 86400 * 365));
 *     $response->withCookie($this->cookies->forget('theme'));
 *
 * The session cookie gets the same flags through {@see sessionParams()}, applied
 * by {@see \Handlr\Session\Session::start()}.
 */
final readonly class Cookies
{
    /** Environments that run on plain http://, where a Secure cookie would never come back. */
    private const array INSECURE_ENVIRONMENTS = ['local', 'testing'];

    public function __construct(private Environment $environment) {}

    /**
     * @param int $expires Unix time it expires at; 0 for a session cookie
     * @param bool $httpOnly false only for a cookie that browser JS must read (the CSRF token)
     */
    public function make(
        string $name,
        string $value,
        int $expires = 0,
        bool $httpOnly = true,
        string $sameSite = Cookie::LAX,
        string $path = '/',
        ?string $domain = null,
    ): Cookie {
        return new Cookie($name, $value, $expires, $path, $domain, $this->secure(), $httpOnly, $sameSite);
    }

    /** An expired cookie that deletes `$name`. Path and domain must match the ones it was set with. */
    public function forget(string $name, string $path = '/', ?string $domain = null): Cookie
    {
        return $this->make($name, '', path: $path, domain: $domain)->expired();
    }

    /** Whether cookies are sent with the Secure flag in this environment. */
    public function secure(): bool
    {
        return !in_array($this->environment->name(), self::INSECURE_ENVIRONMENTS, true);
    }

    /**
     * Flags for PHP's own session cookie, in `session_set_cookie_params()` form.
     *
     * @return array{lifetime: int, path: string, secure: bool, httponly: bool, samesite: string}
     */
    public function sessionParams(): array
    {
        return [
            'lifetime' => 0,
            'path' => '/',
            'secure' => $this->secure(),
            'httponly' => true,
            'samesite' => Cookie::LAX,
        ];
    }
}
