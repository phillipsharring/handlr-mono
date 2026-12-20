<?php

declare(strict_types=1);

namespace Handlr\Core;

use InvalidArgumentException;

/**
 * One cookie to set on a response.
 *
 * A value object: it holds what `Set-Cookie` will say and nothing else.
 * Build one through {@see Cookies}, which knows the environment and so whether
 * the cookie must be Secure; then put it on a response:
 *
 *     return $response->withCookie($this->cookies->make('remember_token', $token, expires: $at));
 *
 * To delete a cookie, send an expired copy with the same name, path and domain:
 *
 *     return $response->withCookie($this->cookies->forget('remember_token'));
 *
 * The cookie is written when the response is sent, by {@see Response::send()},
 * the only place in the framework that calls `setcookie()`.
 */
final readonly class Cookie
{
    public const string LAX = 'Lax';
    public const string STRICT = 'Strict';
    public const string NONE = 'None';

    /**
     * @param int $expires Unix time it expires at; 0 for a session cookie (gone when the browser closes)
     */
    public function __construct(
        public string $name,
        public string $value,
        public int $expires = 0,
        public string $path = '/',
        public ?string $domain = null,
        public bool $secure = true,
        public bool $httpOnly = true,
        public string $sameSite = self::LAX,
    ) {
        if ($name === '' || preg_match('/[=,; \t\r\n\013\014]/', $name) === 1) {
            throw new InvalidArgumentException("Invalid cookie name '{$name}'.");
        }

        if (!in_array($sameSite, [self::LAX, self::STRICT, self::NONE], true)) {
            throw new InvalidArgumentException(
                "Invalid SameSite '{$sameSite}' for cookie '{$name}': use Lax, Strict or None."
            );
        }

        if ($sameSite === self::NONE && !$secure) {
            throw new InvalidArgumentException(
                "Cookie '{$name}' is SameSite=None but not Secure; browsers drop that combination."
            );
        }
    }

    /** A copy that tells the browser to delete the cookie: empty, and expired in 1970. */
    public function expired(): self
    {
        return new self(
            $this->name,
            '',
            1,
            $this->path,
            $this->domain,
            $this->secure,
            $this->httpOnly,
            $this->sameSite,
        );
    }

    /**
     * The options array `setcookie()` takes.
     *
     * @return array{expires: int, path: string, domain: string, secure: bool, httponly: bool, samesite: string}
     */
    public function options(): array
    {
        return [
            'expires' => $this->expires,
            'path' => $this->path,
            'domain' => $this->domain ?? '',
            'secure' => $this->secure,
            'httponly' => $this->httpOnly,
            'samesite' => $this->sameSite,
        ];
    }
}
