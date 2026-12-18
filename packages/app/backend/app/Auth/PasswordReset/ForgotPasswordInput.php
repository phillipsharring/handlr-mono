<?php

declare(strict_types=1);

namespace App\Auth\PasswordReset;

use Handlr\Validation\ValidatedInput;

class ForgotPasswordInput extends ValidatedInput
{
    public string $email = '';

    public function validate(): array
    {
        $errors = $this->runValidation([
            'email' => ['required', 'email'],
        ]);

        if ($errors === []) {
            $this->email = strtolower($this->sanitized('email'));
        }

        return $errors;
    }
}
