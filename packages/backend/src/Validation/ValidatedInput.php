<?php

declare(strict_types=1);

namespace Handlr\Validation;

use Handlr\Handlers\HandlerInput;
use LogicException;

/**
 * Base class for an input that validates itself.
 *
 * It takes the constructor every HandlerInput has, keeps the body and the
 * validator, and gives ValidatesRules what it needs, so an input only declares
 * its fields and its validate method:
 *
 * ```php
 * final class CreateChecklistInput extends ValidatedInput
 * {
 *     public string $name = '';
 *
 *     public function validate(): array
 *     {
 *         $errors = $this->runValidation([
 *             'name' => ['required', 'string|trim,max:120'],
 *         ]);
 *
 *         if ($errors === []) {
 *             $this->name = $this->sanitized('name');
 *         }
 *
 *         return $errors;
 *     }
 * }
 * ```
 *
 * Copy values in from sanitized(), after validation passes: that's the value
 * the rules cleaned (trimmed, cast). The raw request data is still there in
 * $this->body, for fields that have no rules.
 */
abstract class ValidatedInput implements HandlerInput
{
    use ValidatesRules;

    public function __construct(
        protected array $body = [],
        protected ?Validator $validator = null,
    ) {}

    /**
     * The cleaned value of a field that passed its rules, or null if the rules
     * didn't include it.
     */
    protected function sanitized(string $field): mixed
    {
        return $this->validationResult()->sanitized($field);
    }

    protected function getValidator(): Validator
    {
        return $this->validator ?? throw new LogicException(
            static::class . ' was built without a Validator. Build inputs with '
            . 'ValidatedInputFactory, or pass a Validator to the constructor.'
        );
    }

    protected function getBody(): array
    {
        return $this->body;
    }
}
