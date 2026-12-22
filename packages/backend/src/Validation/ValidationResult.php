<?php

declare(strict_types=1);

namespace Handlr\Validation;

/**
 * What one `Validator::validate()` call found: the errors, and the values that
 * passed, sanitized. A value object; each validation gets its own, so two inputs
 * validated with the same Validator never see each other's data.
 */
final class ValidationResult
{
    /**
     * @param array<string, string> $errors    field => message
     * @param array<string, mixed>  $sanitized field => cleaned value
     */
    public function __construct(
        private readonly array $errors,
        private readonly array $sanitized,
    ) {}

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /**
     * @return array<string, string> field => message; empty when everything passed
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * One cleaned value, or all of them with no key.
     */
    public function sanitized(?string $key = null): mixed
    {
        if ($key === null) {
            return $this->sanitized;
        }

        return $this->sanitized[$key] ?? null;
    }
}
