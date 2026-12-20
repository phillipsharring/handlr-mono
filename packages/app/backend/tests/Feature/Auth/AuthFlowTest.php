<?php

declare(strict_types=1);

use App\Auth\AuthCookies;
use App\Auth\Login\PostLoginAttempt;
use App\Auth\Logout\GetLogout;
use App\Auth\RememberMePipe;
use App\Auth\RememberTokens;
use App\Auth\Signup\PostSignup;
use App\Users\Data\UsersTable;
use App\Users\Domain\UserRecord;

/**
 * The sign-in flows, through their pipes, against the test database. Each test
 * runs in a transaction that's rolled back, with an in-memory session.
 */

function signUp(object $test, string $email = 'ada@example.test', string $password = 'correct horse'): UserRecord
{
    $response = $test->runPipe(PostSignup::class, $test->request('POST', '/api/auth/signup', body: [
        'username' => 'ada',
        'email' => $email,
        'password' => $password,
        'password_confirmation' => $password,
    ]));
    expect($test->statusOf($response))->toBe(200);

    return $test->container()->get(UsersTable::class)->findFirst([], ['email' => $email]);
}

function logIn(object $test, string $email, string $password, bool $remember = false)
{
    return $test->runPipe(PostLoginAttempt::class, $test->request('POST', '/api/auth/login', body: [
        'email' => $email,
        'password' => $password,
        'remember_me' => $remember,
    ]));
}

it('signs a new account up and in', function () {
    $user = signUp($this);

    expect($user)->not->toBeNull();
    expect(password_verify('correct horse', $user->password))->toBeTrue();
    expect($this->session()->get('user_id'))->toBe($user->id);
    expect($this->session()->regenerations())->toBe(1);
});

it('logs in, rotating the session, with no remember-me cookie unless asked', function () {
    $user = signUp($this);
    $this->session()->destroy();

    $response = logIn($this, 'ada@example.test', 'correct horse');

    expect($this->statusOf($response))->toBe(200);
    expect($this->session()->get('user_id'))->toBe($user->id);
    expect($response->getCookie(AuthCookies::REMEMBER))->toBeNull();
});

it('refuses a wrong password and leaves the session alone', function () {
    signUp($this);
    $this->session()->destroy();

    $response = logIn($this, 'ada@example.test', 'wrong');

    expect($this->statusOf($response))->toBe(422);
    expect($this->session()->has('user_id'))->toBeFalse();
    expect($response->getCookies())->toBe([]);
});

it('sets a remember-me cookie, storing only the hash of the token', function () {
    $user = signUp($this);

    $response = logIn($this, 'ada@example.test', 'correct horse', remember: true);
    $cookie = $response->getCookie(AuthCookies::REMEMBER);

    expect($cookie)->not->toBeNull();
    expect($cookie->httpOnly)->toBeTrue();
    expect($cookie->secure)->toBeFalse(); // APP_ENV=testing; Secure everywhere else
    expect($cookie->expires)->toBeGreaterThan(time() + 29 * 86400);

    $stored = $this->container()->get(UsersTable::class)->findById($user->id)->remember_token;
    expect($stored)->not->toBe($cookie->value);
    expect($stored)->toBe($this->container()->get(RememberTokens::class)->hash($cookie->value));
});

it('signs a returning visitor in from the remember-me cookie', function () {
    $user = signUp($this);
    $token = logIn($this, 'ada@example.test', 'correct horse', remember: true)->getCookie(AuthCookies::REMEMBER)->value;
    $this->session()->destroy();

    $response = $this->runPipe(RememberMePipe::class, $this->request(cookies: [AuthCookies::REMEMBER => $token]));

    expect($this->session()->get('user_id'))->toBe($user->id);
    expect($response->getCookie(AuthCookies::REMEMBER))->toBeNull();
});

it('drops a remember-me cookie it does not recognise', function () {
    $response = $this->runPipe(RememberMePipe::class, $this->request(cookies: [AuthCookies::REMEMBER => 'stale']));

    expect($this->session()->has('user_id'))->toBeFalse();
    expect($response->getCookie(AuthCookies::REMEMBER)?->expires)->toBe(1);
});

it('logs out: ends the session, forgets the token and clears the cookie', function () {
    $user = signUp($this);
    logIn($this, 'ada@example.test', 'correct horse', remember: true);

    $response = $this->runPipe(GetLogout::class, $this->request('GET', '/api/auth/logout'));

    expect($this->statusOf($response))->toBe(200);
    expect($this->session()->wasDestroyed())->toBeTrue();
    expect($this->session()->has('user_id'))->toBeFalse();
    expect($response->getCookie(AuthCookies::REMEMBER)?->value)->toBe('');
    expect($this->container()->get(UsersTable::class)->findById($user->id)->remember_token)->toBeNull();
});
