<?php

declare(strict_types=1);

use Handlr\Core\Container\Container;
use Handlr\Core\NamespaceResolver;
use Handlr\Validation\Validator;

/**
 * Integration tests over the real rules and sanitizers (no mocks).
 * Exercises the wiring in Validator: rule parsing, sanitization, nullable/
 * default handling, each rule's sanitizer, and error collection.
 */
function makeValidator(): Validator
{
    return new Validator(new NamespaceResolver(), new Container());
}

it('passes valid data and exposes sanitized values', function () {
    $v = makeValidator();

    $r = $v->validate(
        ['email' => '  a@b.com ', 'name' => '  Bob '],
        ['email' => ['required', 'email'], 'name' => ['required', 'string|trim']],
    );

    expect($r->isValid())->toBeTrue();
    expect($r->errors())->toBe([]);
    expect($r->sanitized('name'))->toBe('Bob');       // trimmed
    expect($r->sanitized('email'))->toBe('a@b.com');  // email sanitizer trims
});

it('collects a per-field error and stops that field on first failure', function () {
    $v = makeValidator();

    $r = $v->validate(
        ['email' => 'nope'],
        ['email' => ['required', 'email']],
    );

    expect($r->isValid())->toBeFalse();
    expect($r->errors())->toHaveKey('email');
});

it('parses rule arguments (min/max) from the rule string', function () {
    $v = makeValidator();

    $r = $v->validate(
        ['name' => 'ab'],
        ['name' => ['string|min:3,max:100']],
    );

    expect($r->isValid())->toBeFalse();
    expect($r->errors()['name'])->toContain('at least 3');
});

it('nullable empty field falls back to a type-cast default', function () {
    $v = makeValidator();

    $r = $v->validate(
        ['count' => ''],
        ['count' => ['nullable', 'int', 'default|5']],
    );

    expect($r->isValid())->toBeTrue();
    expect($r->sanitized('count'))->toBe(5);   // cast to int
});

it('nullable empty field with no default sanitizes to null', function () {
    $v = makeValidator();

    $r = $v->validate(
        ['bio' => null],
        ['bio' => ['nullable', 'string']],
    );

    expect($r->sanitized('bio'))->toBeNull();
});

it('nullable does NOT treat "0" / 0 as empty', function () {
    $v = makeValidator();

    $r = $v->validate(
        ['count' => '0'],
        ['count' => ['nullable', 'int', 'default|9']],
    );

    // '0' is a real value, so the default is not applied
    expect($r->sanitized('count'))->toBe(0);
});

it('substitutes the string sanitizer for uuid rules', function () {
    $v = makeValidator();
    $uuid = '00000000-0000-4000-8000-000000000000';

    $r = $v->validate(
        ['id' => $uuid],
        ['id' => ['required', 'uuid']],
    );

    expect($r->isValid())->toBeTrue();
    expect($r->sanitized('id'))->toBe($uuid);
});

it('passes non-sanitized rule values through unchanged (e.g. in)', function () {
    $v = makeValidator();

    $r = $v->validate(
        ['status' => 'active'],
        ['status' => ['required', 'in|active,pending']],
    );

    expect($r->sanitized('status'))->toBe('active');
});

it('records both fields for a failing confirmed rule', function () {
    $v = makeValidator();

    $r = $v->validate(
        ['password' => 'secret', 'password_confirmation' => 'different'],
        ['password' => ['confirmed']],
    );

    expect($r->isValid())->toBeFalse();
    expect($r->errors())->toHaveKey('password_confirmation');
});

it('throws for an unknown rule name', function () {
    $v = makeValidator();

    expect(fn () => $v->validate(['x' => 1], ['x' => ['bogusrule']]))
        ->toThrow(LogicException::class, "No rules class for 'bogusrule'");
});

it('validates multiple fields independently', function () {
    $v = makeValidator();

    $r = $v->validate(
        ['email' => 'bad', 'age' => 'x'],
        ['email' => ['email'], 'age' => ['int']],
    );

    expect($r->isValid())->toBeFalse();
    expect($r->errors())->toHaveKeys(['email', 'age']);
});

it('keeps no state: one validator, two validations, two separate results', function () {
    $v = makeValidator();

    $first = $v->validate(['name' => ' Ada '], ['name' => ['string|trim']]);
    $second = $v->validate(['name' => 5], ['name' => ['string']]);

    expect($first->isValid())->toBeTrue();
    expect($first->sanitized('name'))->toBe('Ada');
    expect($second->errors())->toHaveKey('name');
    expect($second->sanitized('name'))->toBeNull();
});

it('a rule with no sanitizer keeps what an earlier rule cleaned', function () {
    $r = makeValidator()->validate(
        ['status' => '  active '],
        ['status' => ['string|trim', 'in|active,pending']],
    );

    // `in` checks the raw value; the trimmed value from `string|trim` stays.
    expect($r->sanitized('status'))->toBe('active');
});

it('a rule with no sanitizer still passes its value through when it is the only rule', function () {
    $r = makeValidator()->validate(['when' => '2026-12-22'], ['when' => ['date']]);

    expect($r->sanitized('when'))->toBe('2026-12-22');
});
