<?php

declare(strict_types=1);

namespace App\Auth\Signup;

use Handlr\Validation\ValidatedInput;

class SignupInput extends ValidatedInput
{
    public string $username = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function validate(): array
    {
        $errors = $this->runValidation([
            'username' => ['required', 'string|trim,min:3,max:30'],
            'email' => ['required', 'string|trim,min:1,max:255'],
            'password' => ['required', 'string|min:8,max:255', 'confirmed'],
        ]);

        if ($errors === []) {
            $this->username = $this->sanitized('username');
            $this->email = $this->sanitized('email');
            $this->password = $this->sanitized('password');
            $this->password_confirmation = (string) ($this->body['password_confirmation'] ?? '');
        }

        return $errors;
    }
}
