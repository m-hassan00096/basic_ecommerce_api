<?php

namespace App\Http\Requests\Clients;

final class ResendOtpRequest extends EmailRequest
{
    public function rules(): array
    {
        return parent::rules() + ['purpose' => ['required', 'string', 'in:registration,activation,recovery']];
    }
}
