<?php

declare(strict_types=1);

namespace Handlr\Session;

use Handlr\Core\Cookies;
use SessionHandlerInterface;

/**
 * Session management using PHP's native session handling.
 *
 * Wraps PHP's `$_SESSION` superglobal with a clean interface and supports
 * pluggable storage backends via `SessionHandlerInterface`.
 *
 * ## Setup with database storage
 *
 * ```php
 * // In bootstrap/container setup
 * $db = new Db($config);
 * $handler = new DatabaseSessionDriver($db, 'sessions');
 * $session = new Session($handler);
 *
 * // Register in container
 * $container->set(SessionInterface::class, $session);
 * ```
 *
 * ## Setup with default file storage
 *
 * ```php
 * $session = new Session(new \SessionHandler());
 * ```
 *
 * ## Starting the session
 *
 * Sessions must be started before use, typically in a middleware pipe:
 *
 * ```php
 * class SessionPipe implements Pipe
 * {
 *     public function __construct(private SessionInterface $session) {}
 *
 *     public function handle(Request $request, Response $response, array $args, callable $next): Response
 *     {
 *         $this->session->start();
 *         return $next($request, $response, $args);
 *     }
 * }
 * ```
 *
 * ## Working with session data
 *
 * ```php
 * // Store user info after login
 * $session->set('user_id', $user->id);
 * $session->set('user_role', $user->role);
 *
 * // Retrieve later
 * $userId = $session->get('user_id');
 * $role = $session->get('user_role', 'guest');  // Default if not set
 *
 * // Check if logged in
 * if ($session->has('user_id')) {
 *     // Authenticated
 * }
 *
 * // Flash messages
 * $session->set('flash', 'Profile updated successfully');
 * // ... after displaying ...
 * $session->remove('flash');
 * ```
 *
 * ## Logout
 *
 * ```php
 * class LogoutHandler implements Handler
 * {
 *     public function __construct(
 *         private SessionInterface $session,
 *         private HandlerResult $result
 *     ) {}
 *
 *     public function handle(HandlerInput $input): ?HandlerResult
 *     {
 *         $this->session->destroy();
 *         return $this->result->ok(['message' => 'Logged out']);
 *     }
 * }
 * ```
 *
 * ## Session cookie flags
 *
 * Given a {@see Cookies}, start() sets the session cookie's flags first:
 * HttpOnly, SameSite=Lax, path `/`, and Secure everywhere except the `local`
 * and `testing` environments; and it turns on `session.use_only_cookies`. The
 * Kernel passes one, so an app doesn't configure these itself. Other settings
 * (lifetime, gc) still go in php.ini or ini_set() before start():
 *
 * ```php
 * ini_set('session.gc_maxlifetime', '86400');
 * ```
 */
class Session implements SessionInterface
{
    /**
     * Whether the session has been started.
     */
    private bool $started = false;

    /**
     * Create a new session instance.
     *
     * @param SessionHandlerInterface $handler Storage backend (database, files, Redis, etc.)
     * @param Cookies|null $cookies Sets the session cookie flags in start(); the Kernel passes one
     */
    public function __construct(
        SessionHandlerInterface $handler,
        private readonly ?Cookies $cookies = null,
    ) {
        session_set_save_handler($handler, true);
    }

    /**
     * Start the session.
     *
     * Safe to call multiple times - only starts if not already started
     * and no session is currently active.
     *
     * When a non-empty id is supplied it is adopted via `session_id()` before
     * the session opens, so the same server-side store is reused no matter how
     * the id reached us (cookie, header, bearer, CLI). *Where* the id comes from
     * is a {@see SessionTransport}'s job, not this method's. Pass null to let
     * PHP use its default (read the cookie, or mint a fresh id).
     *
     * @param string|null $sessionId Session id to adopt, or null for PHP default.
     */
    public function start(?string $sessionId = null): void
    {
        if (!$this->started && session_status() === PHP_SESSION_NONE) {
            if ($this->cookies !== null) {
                ini_set('session.use_only_cookies', '1');
                session_set_cookie_params($this->cookies->sessionParams());
            }
            if ($sessionId !== null && $sessionId !== '') {
                session_id($sessionId);
            }
            session_start();
            $this->started = true;
        }
    }

    /**
     * Get the current session id.
     *
     * Useful on the way out for handing a freshly minted id back to a cookieless
     * client via a {@see SessionTransport}. Returns '' when no session is active.
     *
     * @return string The active session id, or '' when none is active.
     */
    public function id(): string
    {
        return session_id() ?: '';
    }

    /**
     * Get a value from the session.
     *
     * @param string $key     The session key
     * @param mixed  $default Value to return if key doesn't exist
     *
     * @return mixed The stored value or default
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    /**
     * Store a value in the session.
     *
     * @param string $key   The session key
     * @param mixed  $value The value to store (must be serializable)
     */
    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    /**
     * Remove a value from the session.
     *
     * @param string $key The session key to remove
     */
    public function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /**
     * Check if a key exists in the session.
     *
     * @param string $key The session key to check
     *
     * @return bool True if the key exists and is not null
     */
    public function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    /**
     * Regenerate the session ID.
     *
     * Creates a new session ID and optionally deletes the old session data
     * from the storage backend. Preserves all current session data under
     * the new ID.
     *
     * @param bool $deleteOld Whether to delete the old session data (default: true)
     */
    public function regenerate(bool $deleteOld = true): void
    {
        if ($this->started && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id($deleteOld);
        }
    }

    /**
     * Destroy the session completely.
     *
     * Removes all data and invalidates the session.
     * The session cookie remains but the server-side data is gone.
     */
    public function destroy(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            session_destroy();
            $this->started = false;
        }
    }
}
