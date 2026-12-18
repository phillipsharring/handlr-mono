<?php

declare(strict_types=1);

namespace App\Auth\PasswordReset;

use Handlr\Validation\ValidatedInput;

class ResetPasswordInput extends ValidatedInput
{
    public string $token = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function validate(): array
    {
        $errors = $this->runValidation([
            'token' => ['required', 'string|trim'],
            'password' => ['required', 'string|min:8,max:255', 'confirmed'],
        ]);

        if ($errors === []) {
            $this->token = $this->sanitized('token');
            $this->password = $this->sanitized('password');
            $this->password_confirmation = (string) ($this->body['password_confirmation'] ?? '');
        }

        return $errors;
    }
}
