<?php

declare(strict_types=1);

use Handlr\Handlers\HandlerInput;
use Handlr\Validation\Rules\RuleValidatorFactory;
use Handlr\Validation\Sanitizers\SanitizerFactory;
use Handlr\Validation\ValidatedInput;
use Handlr\Validation\Validator;

final class ValidatedInputTestInput extends ValidatedInput
{
    public string $name = '';
    public bool $subscribe = false;

    public function validate(): array
    {
        $errors = $this->runValidation([
            'name' => ['required', 'string|trim,max:20'],
        ]);

        if ($errors === []) {
            $this->name = $this->sanitized('name');
            $this->subscribe = !empty($this->body['subscribe']);
        }

        return $errors;
    }
}

function validatedInputValidator(): Validator
{
    return new Validator(new RuleValidatorFactory(), new SanitizerFactory());
}

it('is a HandlerInput with the standard constructor', function () {
    expect(new ValidatedInputTestInput([], validatedInputValidator()))
        ->toBeInstanceOf(HandlerInput::class);
});

it('copies sanitized values in once validation passes', function () {
    $input = new ValidatedInputTestInput(
        ['name' => '  Groceries  ', 'subscribe' => '1'],
        validatedInputValidator(),
    );

    expect($input->validate())->toBe([]);
    expect($input->name)->toBe('Groceries');
    expect($input->subscribe)->toBeTrue();
});

it('returns the errors and leaves the fields alone when validation fails', function () {
    $input = new ValidatedInputTestInput(['name' => ''], validatedInputValidator());

    expect($input->validate())->toHaveKey('name');
    expect($input->name)->toBe('');
});

it('gives has() for partial updates', function () {
    $input = new ValidatedInputTestInput(['name' => 'x'], validatedInputValidator());

    expect($input->has('name'))->toBeTrue();
    expect($input->has('subscribe'))->toBeFalse();
});

it('explains a missing Validator instead of a bare type error', function () {
    (new ValidatedInputTestInput(['name' => 'x']))->validate();
})->throws(LogicException::class, 'was built without a Validator');
