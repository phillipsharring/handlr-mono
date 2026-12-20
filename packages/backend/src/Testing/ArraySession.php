<?php

declare(strict_types=1);

namespace Handlr\Testing;

use Handlr\Session\SessionInterface;

/**
 * An in-memory session for tests: no `$_SESSION`, no cookie, no storage.
 *
 * {@see TestCase} binds a fresh one as the SessionInterface before each test, so
 * a pipe that signs somebody in or out can be run and its session checked:
 *
 *     $this->runPipe(PostLoginAttempt::class, $this->request('POST', body: [...]));
 *     expect($this->session()->get('user_id'))->toBe($user->id);
 *
 * regenerate() gives the session a new id, the way the real one does, so a test
 * can assert that sign-in rotated it.
 */
final class ArraySession implements SessionInterface
{
    /** @var array<string, mixed> */
    private array $data = [];

    private string $id = 'test-session';

    private int $regenerations = 0;

    private bool $destroyed = false;

    public function start(?string $sessionId = null): void
    {
        if ($sessionId !== null && $sessionId !== '') {
            $this->id = $sessionId;
        }
    }

    public function id(): string
    {
        return $this->id;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($this->data[$key]);
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    public function regenerate(bool $deleteOld = true): void
    {
        $this->regenerations++;
        $this->id = 'test-session-' . $this->regenerations;
    }

    public function destroy(): void
    {
        $this->data = [];
        $this->destroyed = true;
    }

    /** @return array<string, mixed> Everything in the session, for assertions. */
    public function all(): array
    {
        return $this->data;
    }

    /** How many times regenerate() was called. */
    public function regenerations(): int
    {
        return $this->regenerations;
    }

    /** Whether destroy() was called. */
    public function wasDestroyed(): bool
    {
        return $this->destroyed;
    }
}
