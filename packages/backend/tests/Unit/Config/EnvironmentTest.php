<?php

declare(strict_types=1);

use Adbar\Dot;
use Handlr\Config\Config;
use Handlr\Config\Environment;

function environmentWith(array $app): Environment
{
    return new Environment(new Config(new Dot(['app' => $app])));
}

it('treats a missing app.env as production', function () {
    $env = environmentWith([]);

    expect($env->name())->toBe('production');
    expect($env->isProduction())->toBeTrue();
});

it('normalizes the environment name', function () {
    expect(environmentWith(['env' => ' Production '])->isProduction())->toBeTrue();
    expect(environmentWith(['env' => 'local'])->name())->toBe('local');
});

it('is in debug only when app.debug is on and the env is not production', function () {
    expect(environmentWith(['env' => 'local', 'debug' => true])->isDebug())->toBeTrue();
    expect(environmentWith(['env' => 'local', 'debug' => 'true'])->isDebug())->toBeTrue();
    expect(environmentWith(['env' => 'local', 'debug' => false])->isDebug())->toBeFalse();
    expect(environmentWith(['env' => 'local'])->isDebug())->toBeFalse();
});

it('never reports debug in production, even with app.debug on', function () {
    expect(environmentWith(['env' => 'production', 'debug' => true])->isDebug())->toBeFalse();
    expect(environmentWith(['debug' => true])->isDebug())->toBeFalse();
});
