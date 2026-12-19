<?php

declare(strict_types=1);

namespace Handlr\Handlers;

/**
 * Interface for business logic handlers.
 *
 * Handlers encapsulate domain/business logic separate from HTTP concerns.
 * They receive typed input and return structured results, making them
 * easy to test and reuse across different contexts (HTTP, CLI, events, etc.).
 *
 * ## Basic implementation
 *
 * ```php
 * class CreateUserHandler implements Handler
 * {
 *     public function __construct(
 *         private UsersTable $users,
 *         private Mailer $mailer,
 *         private HandlerResult $result
 *     ) {}
 *
 *     public function handle(HandlerInput $input): ?HandlerResult
 *     {
 *         $user = new UserRecord([
 *             'name' => $input->name,
 *             'email' => $input->email,
 *         ]);
 *
 *         $this->users->insert($user);
 *         $this->mailer->sendWelcome($user);
 *
 *         return $this->result->ok(['user' => $user->toArray()]);
 *     }
 * }
 * ```
 *
 * ## Usage with a Pipe (HTTP layer)
 *
 * ```php
 * class CreateUserPipe implements Pipe
 * {
 *     public function handle(Request $request): Response
 *     {
 *         $input = $request->asInput(CreateUserInput::class);
 *         $handler = new CreateUserHandler($this->users, $this->mailer);
 *         $result = $handler->handle($input);
 *
 *         return $result?->toResponse() ?? Response::json(['error' => 'No result']);
 *     }
 * }
 * ```
 *
 * ## Usage in tests
 *
 * ```php
 * public function testCreatesUser(): void
 * {
 *     $handler = new CreateUserHandler($this->users, $this->mailer);
 *     $input = new CreateUserInput(['name' => 'John', 'email' => 'john@example.com']);
 *
 *     $result = $handler->handle($input);
 *
 *     $this->assertTrue($result->success);
 *     $this->assertEquals('John', $result->data['user']['name']);
 * }
 * ```
 *
 * ## Usage from CLI or events
 *
 * ```php
 * // CLI command
 * $handler = $container->get(CreateUserHandler::class);
 * $result = $handler->handle(new CreateUserInput(['name' => 'John', 'email' => 'john@example.com']));
 *
 * // Event listener: events are HandlerInputs too
 * $eventManager->dispatch('user.created', new UserCreatedEvent(['user_id' => $user->id]));
 * ```
 *
 * A handler takes exactly one shape: a HandlerInput. Passing a raw array is a
 * TypeError, so a missing input class fails loud at the call site instead of
 * surfacing later as a null field.
 */
interface Handler
{
    /**
     * Execute the handler's business logic.
     *
     * @param HandlerInput $input Typed input object (an event payload is one too)
     *
     * @return HandlerResult|null Result with success/failure status and data
     */
    public function handle(HandlerInput $input): ?HandlerResult;
}
