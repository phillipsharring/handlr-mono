<?php

declare(strict_types=1);

use Handlr\Core\EventManager;
use Handlr\Handlers\Handler;
use Handlr\Handlers\HandlerInput;
use Handlr\Handlers\HandlerResult;
use Handlr\Handlers\NoInput;
use Handlr\Validation\Validator;

class EventManagerTestEvent implements HandlerInput
{
    public function __construct(public array $body = [], ?Validator $validator = null) {}
}

class EventManagerTestListener implements Handler
{
    public array $seen = [];

    public function __construct(private string $name, private ArrayObject $log) {}

    public function handle(HandlerInput $input): ?HandlerResult
    {
        $this->log[] = $this->name;
        $this->seen[] = $input;

        return null;
    }
}

it('passes the event payload to every listener, in registration order', function () {
    $log = new ArrayObject();
    $first = new EventManagerTestListener('first', $log);
    $second = new EventManagerTestListener('second', $log);

    $events = new EventManager();
    $events->register('thing.happened', $first);
    $events->register('thing.happened', $second);

    $event = new EventManagerTestEvent(['id' => 'abc']);
    $events->dispatch('thing.happened', $event);

    expect($log->getArrayCopy())->toBe(['first', 'second']);
    expect($first->seen[0])->toBe($event);
    expect($second->seen[0])->toBe($event);
});

it('is a no-op for an event with no listeners', function () {
    $events = new EventManager();
    $events->dispatch('nobody.listens', new EventManagerTestEvent());

    expect(true)->toBeTrue();
});

it('rejects a raw array payload: events are typed inputs', function () {
    $events = new EventManager();

    expect(fn () => $events->dispatch('thing.happened', ['id' => 'abc']))
        ->toThrow(TypeError::class);
});

it('rejects a raw array passed straight to a handler', function () {
    $handler = new EventManagerTestListener('solo', new ArrayObject());

    expect(fn () => $handler->handle(['id' => 'abc']))
        ->toThrow(TypeError::class);
});

it('accepts NoInput for a handler that needs no data', function () {
    $handler = new EventManagerTestListener('solo', new ArrayObject());
    $handler->handle(new NoInput());

    expect($handler->seen[0])->toBeInstanceOf(NoInput::class);
});
