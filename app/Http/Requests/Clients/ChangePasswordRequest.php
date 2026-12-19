<?php

namespace App\Http\Requests\Clients;

use App\Http\Requests\ValidatesNewPassword;
use Illuminate\Foundation\Http\FormRequest;

final class ChangePasswordRequest extends FormRequest
{
    use ValidatesNewPassword;

    public function rules(): array
    {
        return ['currentPassword' => ['required', 'string', 'different:password']] + $this->newPasswordRules();
    }
}
