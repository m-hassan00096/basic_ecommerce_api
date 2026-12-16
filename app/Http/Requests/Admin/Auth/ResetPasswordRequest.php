<?php

namespace App\Http\Requests\Admin\Auth;

use App\Http\Requests\Admin\ValidatesNewPassword;

final class ResetPasswordRequest extends StaffEmailRequest
{
    use ValidatesNewPassword;

    public function rules(): array
    {
        return parent::rules() + [
            'otp' => ['bail', 'required', 'string', 'regex:/\A[0-9]{6}\z/'],
        ] + $this->newPasswordRules();
    }
}
