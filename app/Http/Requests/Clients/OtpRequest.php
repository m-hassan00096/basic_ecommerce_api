<?php

namespace App\Http\Requests\Clients;

class OtpRequest extends EmailRequest
{
    public function rules(): array
    {
        return parent::rules() + ['otp' => ['bail', 'required', 'string', 'regex:/\A[0-9]{6}\z/']];
    }
}
