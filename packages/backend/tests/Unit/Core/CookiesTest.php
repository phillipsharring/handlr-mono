<?php

declare(strict_types=1);

use Adbar\Dot;
use Handlr\Config\Config;
use Handlr\Config\Environment;
use Handlr\Core\Cookie;
use Handlr\Core\Cookies;
use Handlr\Core\Request;
use Handlr\Core\Response;
use Handlr\Csrf\CsrfService;
use Handlr\Csrf\EnsureCsrfTokenPipe;
use Handlr\Testing\ArraySession;

function cookiesIn(?string $env): Cookies
{
    $app = $env === null ? [] : ['env' => $env];

    return new Cookies(new Environment(new Config(new Dot(['app' => $app]))));
}

it('makes HttpOnly, SameSite=Lax cookies on path / by default', function () {
    $cookie = cookiesIn('production')->make('remember_token', 'abc', expires: 1_900_000_000);

    expect($cookie->options())->toBe([
        'expires' => 1_900_000_000,
        'path' => '/',
        'domain' => '',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
});

it('is Secure everywhere but local and testing, and fails closed', function (?string $env, bool $secure) {
    expect(cookiesIn($env)->make('a', 'b')->secure)->toBe($secure);
    expect(cookiesIn($env)->secure())->toBe($secure);
    expect(cookiesIn($env)->sessionParams()['secure'])->toBe($secure);
})->with([
    'production' => ['production', true],
    'staging' => ['staging', true],
    'missing env' => [null, true],
    'local' => ['local', false],
    'testing' => ['testing', false],
]);

it('forgets a cookie with an empty, expired copy on the same path', function () {
    $gone = cookiesIn('production')->forget('remember_token', '/app');

    expect($gone->name)->toBe('remember_token');
    expect($gone->value)->toBe('');
    expect($gone->expires)->toBe(1);
    expect($gone->path)->toBe('/app');
    expect($gone->secure)->toBeTrue();
});

it('refuses a bad name, an unknown SameSite, and SameSite=None without Secure', function () {
    expect(fn() => new Cookie('bad name', 'x'))->toThrow(InvalidArgumentException::class);
    expect(fn() => new Cookie('', 'x'))->toThrow(InvalidArgumentException::class);
    expect(fn() => new Cookie('a', 'x', sameSite: 'lax'))->toThrow(InvalidArgumentException::class, 'Invalid SameSite');
    expect(fn() => new Cookie('a', 'x', secure: false, sameSite: Cookie::NONE))
        ->toThrow(InvalidArgumentException::class, 'not Secure');
    expect((new Cookie('a', 'x', sameSite: Cookie::NONE))->sameSite)->toBe('None');
});

it('reads request cookies, treating missing, empty and non-string as null', function () {
    $request = new Request([], [], '', [], [], ['remember_token' => 'abc', 'empty' => '', 'list' => ['x']]);

    expect($request->cookie('remember_token'))->toBe('abc');
    expect($request->cookie('empty'))->toBeNull();
    expect($request->cookie('list'))->toBeNull();
    expect($request->cookie('nope'))->toBeNull();
    expect((new Request([], [], '', [], []))->cookie('remember_token'))->toBeNull();
});

it('carries cookies on the response without changing the original', function () {
    $cookies = cookiesIn('production');
    $plain = new Response();
    $with = $plain->withCookie($cookies->make('theme', 'dark'));

    expect($plain->getCookies())->toBe([]);
    expect($with->getCookie('theme')?->value)->toBe('dark');
    expect($with->getCookie('nope'))->toBeNull();
});

it('replaces a cookie with the same name and path, and keeps one on another path', function () {
    $cookies = cookiesIn('production');
    $response = (new Response())
        ->withCookie($cookies->make('theme', 'dark'))
        ->withCookie($cookies->make('theme', 'light'))
        ->withCookie($cookies->make('theme', 'blue', path: '/admin'));

    expect(array_map(fn(Cookie $c) => [$c->path, $c->value], $response->getCookies()))
        ->toBe([['/', 'light'], ['/admin', 'blue']]);
});

it('puts the CSRF token in a JS-readable cookie whose Secure flag follows the environment', function (string $env, bool $secure) {
    $session = new ArraySession();
    $pipe = new EnsureCsrfTokenPipe(new CsrfService($session), cookiesIn($env));

    $response = $pipe->handle(
        new Request([], [], '', [], []),
        new Response(),
        [],
        fn(Request $req, Response $res, array $args): Response => $res,
    );

    $cookie = $response->getCookie('XSRF-TOKEN');
    expect($cookie?->value)->toBe($session->get('csrf_token'));
    expect($cookie?->httpOnly)->toBeFalse();
    expect($cookie?->secure)->toBe($secure);
    expect($response->getHeader('X-CSRF-Token'))->toBe($cookie?->value);
})->with([
    'production, even when the request looks like plain HTTP' => ['production', true],
    'local' => ['local', false],
]);
