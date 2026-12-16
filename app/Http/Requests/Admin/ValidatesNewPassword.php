<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rules\Password;

trait ValidatesNewPassword
{
    protected function passwordRules(): array
    {
        return ['required', 'string', Password::min(8)->mixedCase()->numbers()];
    }

    protected function newPasswordRules(): array
    {
        return [
            'password' => $this->passwordRules(),
            'passwordConfirmation' => ['required', 'string', 'same:password'],
        ];
    }
}
