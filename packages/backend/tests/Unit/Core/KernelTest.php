<?php

declare(strict_types=1);

use Handlr\Core\Container\Container;
use Handlr\Core\Kernel;
use Handlr\Database\Change;
use Handlr\Database\ChangeRecorder;
use Handlr\Database\NullRecorder;
use Handlr\Session\CookieTransport;
use Handlr\Session\SessionTransport;

// ── Fixtures ──

final class KernelTestRecorder implements ChangeRecorder
{
    public function isRecording(): bool
    {
        return true;
    }

    public function record(Change $change): void {}
}

/**
 * The Kernel is a singleton with a private constructor, and initialize() needs a
 * whole app on disk. These tests only care about the replaceable defaults, so
 * build a bare Kernel around a container and run just that step.
 */
function kernelDefaultsFor(Container $container): void
{
    $class = new ReflectionClass(Kernel::class);
    $kernel = $class->newInstanceWithoutConstructor();
    $class->getProperty('container')->setValue($kernel, $container);
    $class->getMethod('registerReplaceableDefaults')->invoke($kernel);
}

// ── ChangeRecorder ──

it('keeps the ChangeRecorder a provider registered before the Kernel started', function () {
    $container = new Container();
    $container->bind(ChangeRecorder::class, KernelTestRecorder::class);   // a module's register()

    kernelDefaultsFor($container);

    expect($container->get(ChangeRecorder::class))->toBeInstanceOf(KernelTestRecorder::class);
});

it('keeps a ChangeRecorder registered as a singleton, too', function () {
    $container = new Container();
    $recorder = new KernelTestRecorder();
    $container->singleton(ChangeRecorder::class, $recorder);

    kernelDefaultsFor($container);

    expect($container->get(ChangeRecorder::class))->toBe($recorder);
});

it('falls back to NullRecorder when nothing registered a ChangeRecorder', function () {
    $container = new Container();

    kernelDefaultsFor($container);

    expect($container->get(ChangeRecorder::class))->toBeInstanceOf(NullRecorder::class);
});

// ── SessionTransport ──

it('keeps the SessionTransport the app registered in bootstrap', function () {
    $container = new Container();
    $transport = $this->createMock(SessionTransport::class);
    $container->singleton(SessionTransport::class, $transport);   // e.g. a HeaderTransport

    kernelDefaultsFor($container);

    expect($container->get(SessionTransport::class))->toBe($transport);
});

it('falls back to CookieTransport when nothing registered a SessionTransport', function () {
    $container = new Container();

    kernelDefaultsFor($container);

    expect($container->get(SessionTransport::class))->toBeInstanceOf(CookieTransport::class);
});
