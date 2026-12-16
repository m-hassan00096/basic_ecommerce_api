<?php

namespace App\Http\Requests\Admin\Auth;

use App\Http\Requests\Admin\ValidatesNewPassword;
use Illuminate\Foundation\Http\FormRequest;

final class ChangePasswordRequest extends FormRequest
{
    use ValidatesNewPassword;

    public function rules(): array
    {
        return [
            'currentPassword' => ['required', 'string'],
        ] + $this->newPasswordRules();
    }
}
