<?php

namespace App\Http\Requests\Admin\Auth;

use Illuminate\Validation\Rules\Password;

trait ValidatesNewPassword
{
    protected function newPasswordRules(): array
    {
        return [
            'password' => ['required', 'string', Password::min(8)->mixedCase()->numbers()],
            'passwordConfirmation' => ['required', 'string', 'same:password'],
        ];
    }
}
