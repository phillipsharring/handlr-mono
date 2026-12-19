<?php

declare(strict_types=1);

namespace App\Auth\Login;

use App\Auth\Login\Domain\Events\UserLoggedInEvent;
use App\Auth\RememberTokens;
use App\Users\Data\UsersTable;
use App\Users\Domain\UserRecord;
use Handlr\Core\EventManager;
use Handlr\Database\DatabaseException;
use Handlr\Handlers\Handler;
use Handlr\Handlers\HandlerInput;
use Handlr\Handlers\HandlerResult;

/**
 * Checks the credentials and, for remember me, issues a token. Starting the
 * session and setting the cookie are HTTP, so PostLoginAttempt does them.
 *
 * ok() data: the user. ok() meta: `remember_token`, the raw token, when one
 * was issued.
 */
class LoginHandler implements Handler
{
    public function __construct(
        private UsersTable $users,
        private RememberTokens $rememberTokens,
        private EventManager $eventManager,
        private HandlerResult $result
    ) {}

    /**
     * @throws DatabaseException
     */
    public function handle(LoginInput|HandlerInput $input): ?HandlerResult
    {
        $email = $input->email;
        $password = $input->password;

        /** @var UserRecord|null $user */
        $user = $this->users->findFirst([], ['email' => $email]);

        if ($user === null) {
            return $this->result->fail(['Invalid email or password.']);
        }

        if (!password_verify($password, $user->password)) {
            return $this->result->fail(['Invalid email or password.']);
        }

        if ($user->blocked_at !== null) {
            return $this->result->fail(['This account has been blocked.']);
        }

        $meta = [];
        if ($input->remember_me) {
            $meta['remember_token'] = $this->rememberTokens->issue($user);
        }

        // Dispatch login event for Daily Tribute and other on_login effects
        $this->eventManager->dispatch('user.logged_in', new UserLoggedInEvent([
            'user_id' => $user->id,
        ]));

        return $this->result->ok($user, $meta);
    }
}
