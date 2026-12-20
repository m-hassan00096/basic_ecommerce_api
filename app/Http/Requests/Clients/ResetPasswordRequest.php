<?php

namespace App\Http\Requests\Clients;

use App\Http\Requests\ValidatesNewPassword;

final class ResetPasswordRequest extends OtpRequest
{
    use ValidatesNewPassword;

    public function rules(): array
    {
        return parent::rules() + $this->newPasswordRules();
    }
}
