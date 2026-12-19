<?php

declare(strict_types=1);

namespace App\Auth;

use App\Users\Data\UsersTable;
use App\Users\Domain\UserRecord;
use Handlr\Database\DatabaseException;

/**
 * Remember-me tokens, on the data side. The cookie that carries one is
 * AuthCookies' job; this class never sees HTTP.
 *
 * The users table holds the token's SHA-256, never the token, so a copy of the
 * database (a backup, a leaked dump) yields nothing that can be replayed as a
 * login. A plain hash is enough: the token is 32 random bytes, so there is
 * nothing to brute-force. A token stored raw (issued before hashing) no longer
 * matches; that costs one login, once.
 */
final class RememberTokens
{
    public function __construct(private readonly UsersTable $users) {}

    /**
     * A new token for this user. Stores its hash and returns the raw token,
     * the only copy, for the cookie.
     *
     * @throws DatabaseException
     */
    public function issue(UserRecord $user): string
    {
        $token = bin2hex(random_bytes(32));
        $user->remember_token = $this->hash($token);
        $this->users->update($user);

        return $token;
    }

    /**
     * The user this token signs in, or null. A blocked account gets no
     * login from a cookie, the same as from a password.
     *
     * @throws DatabaseException
     */
    public function userFor(string $token): ?UserRecord
    {
        /** @var UserRecord|null $user */
        $user = $this->users->findFirst([], ['remember_token' => $this->hash($token)]);

        return $user !== null && $user->blocked_at === null ? $user : null;
    }

    /**
     * Forget this user's token, so no cookie signs them in again.
     *
     * @throws DatabaseException
     */
    public function forget(string $userId): void
    {
        /** @var UserRecord|null $user */
        $user = $this->users->findById($userId);
        if ($user !== null && $user->remember_token !== null) {
            $user->remember_token = null;
            $this->users->update($user);
        }
    }

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
