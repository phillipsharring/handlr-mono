<?php

declare(strict_types=1);

namespace App\Auth\Login;

use Handlr\Validation\ValidatedInput;

class LoginInput extends ValidatedInput
{
    public string $email = '';
    public string $password = '';
    public bool $remember_me = false;

    public function validate(): array
    {
        $errors = $this->runValidation([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if ($errors === []) {
            $this->email = $this->sanitized('email');
            $this->password = (string) $this->sanitized('password');
            $this->remember_me = !empty($this->body['remember_me']);
        }

        return $errors;
    }
}
