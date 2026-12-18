<?php

declare(strict_types=1);

namespace App\Users\Inputs;

use Handlr\Validation\ValidatedInput;

class UserInput extends ValidatedInput
{
    public string $id = '';
    public string $name = '';
    public string $email = '';
    public ?string $password = null;

    public function validateForCreate(): array
    {
        $errors = $this->runValidation([
            'name' => ['required', 'string|trim,min:1,max:255'],
            'email' => ['required', 'string|trim,min:1,max:255'],
            'password' => ['required', 'string|min:8,max:255'],
        ]);

        if ($errors === []) {
            $this->name = $this->sanitized('name');
            $this->email = $this->sanitized('email');
            $this->password = $this->sanitized('password');
        }

        return $errors;
    }

    public function validateForUpdate(): array
    {
        $errors = $this->runValidation([
            'id' => ['required', 'uuid'],
            'name' => ['required', 'string|trim,min:1,max:255'],
            'email' => ['required', 'string|trim,min:1,max:255'],
        ]);

        if ($errors === []) {
            $this->id = $this->sanitized('id');
            $this->name = $this->sanitized('name');
            $this->email = $this->sanitized('email');
        }

        return $errors;
    }

    public function validateId(): array
    {
        $errors = $this->runValidation([
            'id' => ['required', 'uuid'],
        ]);

        if ($errors === []) {
            $this->id = $this->sanitized('id');
        }

        return $errors;
    }
}
