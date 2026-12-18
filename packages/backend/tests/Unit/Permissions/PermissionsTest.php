<?php

declare(strict_types=1);

use Handlr\Authentication\CurrentUser;
use Handlr\Permissions\UserPermissions;
use Handlr\Permissions\PermissionService;
use Handlr\Permissions\PermissionsProviderInterface;
use Handlr\Authentication\NotLoggedInException;

// --- CurrentUser ---------------------------------------------------------

it('auth context starts unauthenticated', function () {
    $ctx = new CurrentUser();
    expect($ctx->isAuthenticated())->toBeFalse();
    expect($ctx->getUserId())->toBeNull();
});

it('auth context reports authenticated once a user id is set', function () {
    $ctx = new CurrentUser();
    $ctx->setUserId('u-1');
    expect($ctx->isAuthenticated())->toBeTrue();
    expect($ctx->getUserId())->toBe('u-1');
});

// --- UserPermissions ------------------------------------------------------

it('authorized user reports roles and permissions', function () {
    $u = new UserPermissions('u-1', ['admin'], ['posts.edit', 'posts.delete']);

    expect($u->id())->toBe('u-1');
    expect($u->hasRole('admin'))->toBeTrue();
    expect($u->hasRole('guest'))->toBeFalse();
    expect($u->hasPermission('posts.edit'))->toBeTrue();
    expect($u->hasPermission('posts.publish'))->toBeFalse();
    expect($u->getRoles())->toBe(['admin']);
    expect($u->getPermissions())->toBe(['posts.edit', 'posts.delete']);
});

it('authorized user uses strict membership checks', function () {
    $u = new UserPermissions('u-1', ['1'], []);
    // '1' role must not match integer 1 loosely
    expect($u->hasRole('2'))->toBeFalse();
});

// --- PermissionService ------------------------------------------------

it('service returns null when nobody is logged in', function () {
    $ctx = new CurrentUser();
    $provider = $this->createMock(PermissionsProviderInterface::class);
    $provider->expects($this->never())->method('getRolesForUser');

    $svc = new PermissionService($ctx, $provider);

    expect($svc->forCurrentUser())->toBeNull();
});

it('service builds the permissions from the provider when logged in', function () {
    $ctx = new CurrentUser();
    $ctx->setUserId('u-9');

    $provider = $this->createMock(PermissionsProviderInterface::class);
    $provider->method('getRolesForUser')->with('u-9')->willReturn(['editor']);
    $provider->method('getPermissionsForUser')->with('u-9')->willReturn(['posts.edit']);

    $svc = new PermissionService($ctx, $provider);
    $permissions = $svc->forCurrentUser();

    expect($permissions)->toBeInstanceOf(UserPermissions::class);
    expect($permissions->id())->toBe('u-9');
    expect($permissions->hasRole('editor'))->toBeTrue();
    expect($permissions->hasPermission('posts.edit'))->toBeTrue();
});

it('service caches the permissions (provider hit once across calls)', function () {
    $ctx = new CurrentUser();
    $ctx->setUserId('u-9');

    $provider = $this->createMock(PermissionsProviderInterface::class);
    $provider->expects($this->once())->method('getRolesForUser')->willReturn([]);
    $provider->expects($this->once())->method('getPermissionsForUser')->willReturn([]);

    $svc = new PermissionService($ctx, $provider);

    $first = $svc->forCurrentUser();
    $second = $svc->forCurrentUser();

    expect($second)->toBe($first); // same instance
});

it('requireForCurrentUser() returns the permissions when logged in', function () {
    $ctx = new CurrentUser();
    $ctx->setUserId('u-9');

    $provider = $this->createMock(PermissionsProviderInterface::class);
    $provider->method('getRolesForUser')->willReturn([]);
    $provider->method('getPermissionsForUser')->willReturn([]);

    $svc = new PermissionService($ctx, $provider);

    expect($svc->requireForCurrentUser()->id())->toBe('u-9');
});

it('requireForCurrentUser() throws NotLoggedInException when unauthenticated', function () {
    $ctx = new CurrentUser();
    $provider = $this->createMock(PermissionsProviderInterface::class);
    $svc = new PermissionService($ctx, $provider);

    expect(fn () => $svc->requireForCurrentUser())->toThrow(NotLoggedInException::class);
});

it('NotLoggedInException defaults to a 401 code', function () {
    $e = new NotLoggedInException();
    expect($e->getCode())->toBe(401);
    expect($e->getMessage())->toBe('Unauthorized');
});
