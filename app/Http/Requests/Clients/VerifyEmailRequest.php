<?php

namespace App\Http\Requests\Clients;

use App\Http\Requests\ValidatesNewPassword;

final class VerifyEmailRequest extends OtpRequest
{
    use ValidatesNewPassword;

    public function rules(): array
    {
        return parent::rules() + $this->newPasswordRules() + ['purpose' => ['sometimes', 'string', 'in:registration,activation']];
    }
}
