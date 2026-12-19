<?php

declare(strict_types=1);

namespace App\Auth;

use Handlr\Config\Environment;

/**
 * The flags on the cookies that carry a login, in one place. HTTP only: pipes
 * use this, handlers never do (see tests/Feature/HandlerBoundaryTest.php).
 *
 * Secure everywhere but local and testing. The deployment decides, not the
 * request: behind a proxy or CDN that ends TLS (CloudFront, a load balancer),
 * PHP sees plain HTTP, so `$_SERVER['HTTPS']` is never "on" and cookies would
 * go out without Secure. Environment fails closed: no `app.env` means
 * production, so a missing setting still sends Secure.
 */
final class AuthCookies
{
    public const REMEMBER = 'remember_token';
    public const REMEMBER_DAYS = 30;

    private const INSECURE_ENVS = ['local', 'testing'];

    public function __construct(private readonly Environment $environment) {}

    /**
     * PHP's own session cookie (PHPSESSID). Call before the session starts.
     * HttpOnly keeps it out of reach of page scripts, so an XSS bug cannot
     * read a login off the page.
     */
    public function configureSession(): void
    {
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        ini_set('session.cookie_secure', $this->secure() ? '1' : '0');
        ini_set('session.use_only_cookies', '1');
    }

    /** The remember-me token the browser sent, if any. */
    public function rememberToken(): ?string
    {
        $token = $_COOKIE[self::REMEMBER] ?? null;

        return is_string($token) && $token !== '' ? $token : null;
    }

    public function setRememberToken(string $token): void
    {
        $this->send($token, time() + self::REMEMBER_DAYS * 86400);
    }

    public function clearRememberToken(): void
    {
        $this->send('', time() - 3600);
    }

    private function secure(): bool
    {
        return !in_array($this->environment->name(), self::INSECURE_ENVS, true);
    }

    /** Once output has started there is no header left to set, as under the test runner. */
    private function send(string $value, int $expires): void
    {
        if (!headers_sent()) {
            setcookie(self::REMEMBER, $value, [
                'expires' => $expires,
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
                'secure' => $this->secure(),
            ]);
        }
    }
}
