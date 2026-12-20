<?php

declare(strict_types=1);

namespace Handlr\Authentication;

class CurrentUser
{
    private ?string $userId = null;

    /** Sign this request in as `$userId`. An empty id is a bug upstream, so it throws. */
    public function setUserId(string $userId): void
    {
        if ($userId === '') {
            throw new \InvalidArgumentException('A user id cannot be empty; use clear() to sign out.');
        }

        $this->userId = $userId;
    }

    /** No user: isAuthenticated() is false again. */
    public function clear(): void
    {
        $this->userId = null;
    }

    public function getUserId(): ?string
    {
        return $this->userId;
    }

    public function isAuthenticated(): bool
    {
        return $this->userId !== null;
    }
}
