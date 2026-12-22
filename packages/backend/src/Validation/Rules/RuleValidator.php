<?php

declare(strict_types=1);

namespace Handlr\Validation\Rules;

/**
 * Interface for validation rules.
 *
 * Each rule validates a specific constraint (e.g., required, email, min length).
 * The Validator finds a rule's class from its name through NamespaceResolver
 * (`not_disposable` → `NotDisposableRule`) and builds it with the container.
 */
interface RuleValidator
{
    /**
     * Validate a value against this rule.
     *
     * @param mixed $value    The value to validate
     * @param array $ruleArgs Arguments parsed from the rule string (e.g., ['min' => '3'])
     * @param array $data     Full input data (for rules that need other fields)
     *
     * @return bool True if valid
     */
    public function validate(mixed $value, array $ruleArgs, array $data = []): bool;

    /**
     * Set the field name being validated (for error messages).
     */
    public function setField(string $field): self;

    /**
     * The sanitizer to run on a value that passed, by name (`'string'` →
     * `StringSanitizer`), or null to leave the value as it is. A rule with no
     * sanitizer never undoes what an earlier rule's sanitizer did.
     */
    public function sanitizer(): ?string;

    /**
     * Get the error message for this rule.
     */
    public function getErrorMessage(): string;

    /**
     * Get errors for other fields (e.g., confirmed rule affects two fields).
     *
     * @return array<string, string> Field => error message
     */
    public function getOtherFieldErrors(): array;
}
