<?php

declare(strict_types=1);

namespace Handlr\Csrf;

use Handlr\Core\Cookies;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Pipes\Pipe;

class EnsureCsrfTokenPipe implements Pipe
{
    public function __construct(
        private readonly CsrfService $csrf,
        private readonly Cookies $cookies,
    ) {}

    public function handle(Request $request, Response $response, array $args, callable $next): Response
    {
        $this->csrf->ensureToken();

        $response = $next($request, $response, $args);

        $token = $this->csrf->ensureToken();

        // Cookie transport: all browser tabs share the same cookie, preventing
        // multi-tab desync that occurs with the in-memory JS variable approach.
        // Not HttpOnly, because JS reads it to send it back as a header. Secure
        // comes from the environment (Cookies), not $_SERVER['HTTPS'], which is
        // empty behind a proxy that terminates TLS.
        $response = $response->withCookie($this->cookies->make('XSRF-TOKEN', $token, httpOnly: false));

        return $response->withHeader('X-CSRF-Token', $token);
    }
}
