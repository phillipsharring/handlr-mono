<?php

declare(strict_types=1);

namespace App\Profile;

use Handlr\Validation\ValidatedInput;

class ProfileInput extends ValidatedInput
{
    public string $user_id = '';
    public string $username = '';
    public string $email = '';
    public string $current_password = '';
    public string $new_password = '';
    public string $new_password_confirmation = '';

    public function validateUsername(): array
    {
        $errors = $this->runValidation([
            'user_id' => ['required', 'uuid'],
            'username' => ['required', 'string|trim,min:3,max:30'],
        ]);

        if ($errors === []) {
            $this->user_id = $this->sanitized('user_id');
            $this->username = $this->sanitized('username');
        }

        return $errors;
    }

    public function validateEmail(): array
    {
        $errors = $this->runValidation([
            'user_id' => ['required', 'uuid'],
            'email' => ['required', 'string|trim,min:1,max:255'],
            'current_password' => ['required', 'string|min:1'],
        ]);

        if ($errors === []) {
            $this->user_id = $this->sanitized('user_id');
            $this->email = $this->sanitized('email');
            $this->current_password = $this->sanitized('current_password');
        }

        return $errors;
    }

    public function validatePassword(): array
    {
        $errors = $this->runValidation([
            'user_id' => ['required', 'uuid'],
            'current_password' => ['required', 'string|min:1'],
            'new_password' => ['required', 'string|min:8,max:255', 'confirmed'],
        ]);

        if ($errors === []) {
            $this->user_id = $this->sanitized('user_id');
            $this->current_password = $this->sanitized('current_password');
            $this->new_password = $this->sanitized('new_password');
            $this->new_password_confirmation = (string) ($this->body['new_password_confirmation'] ?? '');
        }

        return $errors;
    }
}
