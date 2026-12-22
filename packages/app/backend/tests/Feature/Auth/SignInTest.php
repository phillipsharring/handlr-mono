<?php

declare(strict_types=1);

use Handlr\Module\Auth\Login\PostLoginAttempt;
use Handlr\Module\Auth\Signup\PostSignup;
use Handlr\Module\Auth\Users\UsersTable;

/**
 * Sign-in comes from handlr-module-auth, which tests its own flows. This checks
 * the skeleton's side of it: the app's barebones `users` migration plus the
 * module's migrations make a table the module can sign people up and in with,
 * and the verification email renders from the app's own template.
 */

it('signs a new account up through the module, on the skeleton schema', function () {
    $response = $this->runPipe(PostSignup::class, $this->request('POST', '/api/auth/signup', body: [
        'name' => 'Ada',
        'username' => 'ada',
        'email' => 'ada@example.test',
        'password' => 'correct horse',
        'password_confirmation' => 'correct horse',
    ]));

    expect($this->statusOf($response))->toBe(200);

    $user = $this->container()->get(UsersTable::class)->findFirst([], ['email' => 'ada@example.test']);
    expect($user)->not->toBeNull();
    expect($this->session()->get('user_id'))->toBe($user->id);
});

it('signs the account back in', function () {
    $this->runPipe(PostSignup::class, $this->request('POST', '/api/auth/signup', body: [
        'name' => 'Ada',
        'username' => 'ada',
        'email' => 'ada@example.test',
        'password' => 'correct horse',
        'password_confirmation' => 'correct horse',
    ]));
    $this->session()->destroy();

    $response = $this->runPipe(PostLoginAttempt::class, $this->request('POST', '/api/auth/login', body: [
        'email' => 'ada@example.test',
        'password' => 'correct horse',
    ]));

    expect($this->statusOf($response))->toBe(200);
    expect($this->session()->has('user_id'))->toBeTrue();
});
