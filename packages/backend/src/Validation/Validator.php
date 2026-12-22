<?php

declare(strict_types=1);

namespace Handlr\Validation;

use Handlr\Core\Container\ContainerInterface;
use Handlr\Core\NamespaceResolver;
use Handlr\Validation\Rules\RuleValidator;
use Handlr\Validation\Sanitizers\Sanitizer;

/**
 * Data validation and sanitization.
 *
 * Validates input data against rules and returns sanitized values. Keeps no
 * state: each `validate()` returns its own ValidationResult, so one Validator
 * can serve every input.
 *
 * A rule name is found through NamespaceResolver (`not_disposable` →
 * `NotDisposableRule`, in the framework's namespace or one a service provider
 * declared) and built by the container, so a rule can take services in its
 * constructor.
 *
 * ## Basic usage
 *
 * ```php
 * $result = $validator->validate($data, [
 *     'name' => ['required', 'string|min:2,max:100'],
 *     'email' => ['required', 'email'],
 *     'age' => ['int|min:0,max:120'],
 * ]);
 *
 * if ($result->isValid()) {
 *     $sanitized = $result->sanitized();  // All sanitized values
 *     $name = $result->sanitized('name'); // Single value
 * } else {
 *     $errors = $result->errors();  // ['field' => 'error message', ...]
 * }
 * ```
 *
 * ## Rule syntax (DIFFERENT FROM LARAVEL!)
 *
 * Rules use `|` to separate rule name from arguments, and `,` between arguments:
 *
 * ```
 * 'ruleName|arg1,arg2,key:value'
 * ```
 *
 * **NOT like Laravel's `rule:arg1,arg2`** - we use `rule|arg1,arg2`
 *
 * ### Examples
 *
 * ```php
 * // Type rules
 * 'string'                    // Must be a string
 * 'string|min:3'              // String, at least 3 chars
 * 'string|max:100'            // String, at most 100 chars
 * 'string|min:3,max:100'      // String, 3-100 chars
 * 'int'                       // Must be an integer
 * 'int|min:0'                 // Integer >= 0
 * 'int|max:100'               // Integer <= 100
 * 'float'                     // Must be a float
 * 'bool'                      // Must be a boolean
 * 'array'                     // Must be an array
 *
 * // Validation rules
 * 'required'                  // Field must be present and not empty
 * 'email'                     // Must be valid email
 * 'url'                       // Must be valid URL
 * 'uuid'                      // Must be valid UUID
 * 'uuid7'                     // Must be valid UUIDv7
 * 'date'                      // Must be valid date
 * 'in|active,pending,done'    // Must be one of these values
 * 'confirmed'                 // Must match {field}_confirmation
 *
 * // Database rules
 * 'exists|users,id'           // Must exist in database
 * 'unique|users,email'        // Must not exist in database
 * ```
 *
 * ## Nullable fields with defaults
 *
 * ```php
 * $rules = [
 *     'status' => ['nullable', 'string', 'default|active'],  // Default if empty
 *     'count' => ['nullable', 'int', 'default|0'],
 *     'enabled' => ['nullable', 'bool', 'default|true'],
 * ];
 * ```
 *
 * ## In HandlerInput classes
 *
 * Extend ValidatedInput and call `runValidation($rules)` from a validate method;
 * read the cleaned values with `$this->sanitized('field')`.
 *
 * ## Available rules
 *
 * | Rule | Description | Example |
 * |------|-------------|---------|
 * | `required` | Must be present and not empty | `'required'` |
 * | `nullable` | Allow null/empty (skip other rules) | `'nullable'` |
 * | `string` | Must be string, optional min/max | `'string\|min:1,max:255'` |
 * | `int` | Must be integer, optional min/max | `'int\|min:0'` |
 * | `float` | Must be float | `'float'` |
 * | `bool` | Must be boolean | `'bool'` |
 * | `array` | Must be array | `'array'` |
 * | `email` | Valid email address | `'email'` |
 * | `url` | Valid URL | `'url'` |
 * | `uuid` | Valid UUID | `'uuid'` |
 * | `uuid7` | Valid UUIDv7 | `'uuid7'` |
 * | `date` | Valid date | `'date'` |
 * | `in` | Must be in list | `'in\|a,b,c'` |
 * | `min` | Minimum numeric value | `'min\|5'` |
 * | `confirmed` | Must match `{field}_confirmation` | `'confirmed'` |
 * | `exists` | Must exist in DB | `'exists\|users,id'` |
 * | `unique` | Must not exist in DB | `'unique\|users,email'` |
 */
class Validator
{
    public function __construct(
        private readonly NamespaceResolver $resolver,
        private readonly ContainerInterface $container,
    ) {}

    /** Types that support default value casting */
    private const VALID_DEFAULT_TYPES = ['int', 'string', 'bool', 'float', 'array'];

    /**
     * Validate data against rules.
     *
     * @param array $data  Input data to validate
     * @param array $rules Validation rules per field
     */
    public function validate(array $data, array $rules): ValidationResult
    {
        $errors = [];
        $sanitized = [];

        foreach ($rules as $field => $ruleSet) {
            $value = $data[$field] ?? null;
            $this->validateField($data, $field, $ruleSet, $value, $errors, $sanitized);
        }

        return new ValidationResult($errors, $sanitized);
    }

    /**
     * Validate one field against its rule set, adding to the call's errors and
     * sanitized values.
     */
    private function validateField(array $data, string $field, array $ruleSet, $value, array &$errors, array &$sanitized): void
    {
        $isNullable = in_array('nullable', $ruleSet, true);

        if ($isNullable) {
            $default = $this->getDefaultValue($field, $ruleSet);

            if (empty($value) && $value !== '0' && $value !== 0) {
                $sanitized[$field] = $default ? $this->castDefaultValue($default, $ruleSet) : null;
                return;
            }
        }

        foreach ($ruleSet as $rule) {
            if ($rule === 'nullable') {
                continue;
            }

            [$ruleName, $ruleArgs] = $this->parseRuleString($rule);

            $ruleValidator = $this->rule($ruleName, $field);
            if (!$ruleValidator->validate($value, $ruleArgs, $data)) {
                $errors[$ruleValidator->field] = $ruleValidator->getErrorMessage();
                foreach ($ruleValidator->getOtherFieldErrors() as $otherField => $otherError) {
                    $errors[$otherField] = $otherError;
                }
                return;
            }

            $sanitizerName = $ruleValidator->sanitizer();
            if ($sanitizerName === null) {
                // Nothing to clean: keep what an earlier rule's sanitizer made.
                if (!array_key_exists($field, $sanitized)) {
                    $sanitized[$field] = $value;
                }
                continue;
            }

            $sanitized[$field] = $this->sanitizer($sanitizerName)->sanitize($value, $ruleArgs);
        }
    }

    private function rule(string $name, string $field): RuleValidator
    {
        $rule = $this->container->get($this->resolver->resolve('rules', $name));
        if (!$rule instanceof RuleValidator) {
            throw new ValidationException($rule::class . ' must implement ' . RuleValidator::class . '.');
        }
        $rule->setField($field);

        return $rule;
    }

    private function sanitizer(string $name): Sanitizer
    {
        $sanitizer = $this->container->get($this->resolver->resolve('sanitizers', $name));
        if (!$sanitizer instanceof Sanitizer) {
            throw new ValidationException($sanitizer::class . ' must implement ' . Sanitizer::class . '.');
        }

        return $sanitizer;
    }

    /**
     * Extract default value from rule set (e.g., 'default|value').
     */
    private function getDefaultValue(string $field, array &$ruleSet): ?string
    {
        foreach ($ruleSet as $key => $rule) {
            if (strpos($rule, 'default|') === false) {
                continue;
            }

            [, $defaultValue] = explode('|', $rule, 2);
            unset($ruleSet[$key]);

            return $defaultValue;
        }

        return null;
    }

    /**
     * Cast default value to the expected type.
     */
    private function castDefaultValue(?string $defaultValue, array $ruleSet): mixed
    {
        if ($defaultValue === null) {
            return null;
        }

        $expectedType = current(array_intersect($ruleSet, self::VALID_DEFAULT_TYPES)) ?: 'string';

        return match ($expectedType) {
            'int'    => is_numeric($defaultValue) ? (int) $defaultValue : null,
            'float'  => is_numeric($defaultValue) ? (float) $defaultValue : null,
            'bool'   => in_array($defaultValue, ['true', 'false', '1', '0', 'on', 'off'], true)
                ? filter_var($defaultValue, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                : null,
            'array'  => explode(',', $defaultValue),
            default  => (string) $defaultValue,
        };
    }

    /**
     * Parse a rule string into name and arguments.
     *
     * Format: `'ruleName|arg1,arg2,key:value'`
     *
     * - `|` separates rule name from arguments
     * - `,` separates multiple arguments
     * - `:` separates key from value in named args
     *
     * Examples:
     * - `'string'` → `['string', []]`
     * - `'string|min:3'` → `['string', ['min' => '3']]`
     * - `'string|min:3,max:100'` → `['string', ['min' => '3', 'max' => '100']]`
     * - `'in|a,b,c'` → `['in', ['a' => true, 'b' => true, 'c' => true]]`
     */
    private function parseRuleString(string $ruleString): array
    {
        $ruleArray = explode('|', $ruleString, 2);

        $ruleName = $ruleArray[0] ?? '';
        $argsString = $ruleArray[1] ?? '';

        $ruleArgs = [];
        if ($argsString) {
            foreach (explode(',', $argsString) as $argString) {
                if (str_contains($argString, ':')) {
                    [$key, $value] = explode(':', $argString, 2);
                    $ruleArgs[$key] = $value;
                } else {
                    // No colon means it's a boolean flag or enum value
                    $ruleArgs[$argString] = true;
                }
            }
        }

        return [$ruleName, $ruleArgs];
    }
}
