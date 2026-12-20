<?php

declare(strict_types=1);

use Handlr\Authentication\CurrentUser;
use Handlr\Authentication\Pipes\LoadCurrentUserPipe;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Testing\ArraySession;

it('is signed in with a user id and out after clear()', function () {
    $user = new CurrentUser();
    expect($user->isAuthenticated())->toBeFalse();

    $user->setUserId('u-1');
    expect($user->isAuthenticated())->toBeTrue();
    expect($user->getUserId())->toBe('u-1');

    $user->clear();
    expect($user->isAuthenticated())->toBeFalse();
    expect($user->getUserId())->toBeNull();
});

it('refuses an empty user id instead of counting it as signed in', function () {
    expect(fn() => (new CurrentUser())->setUserId(''))->toThrow(InvalidArgumentException::class, 'clear()');
});

it('leaves the request signed out when the session holds no usable user id', function (mixed $stored) {
    $session = new ArraySession();
    $session->set('user_id', $stored);
    $user = new CurrentUser();

    (new LoadCurrentUserPipe($user, $session))->handle(
        new Request([], [], '', [], []),
        new Response(),
        [],
        fn(Request $req, Response $res, array $args): Response => $res,
    );

    expect($user->isAuthenticated())->toBeFalse();
})->with([
    'empty string' => [''],
    'missing' => [null],
    'not a string' => [42],
]);
