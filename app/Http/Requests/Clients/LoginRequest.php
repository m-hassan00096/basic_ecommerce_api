<?php

namespace App\Http\Requests\Clients;

use App\Enums\HttpStatusCodeEnum;

final class LoginRequest extends EmailRequest
{
    protected function prepareForValidation(): void
    {
        abort_unless($this->hasSession(), HttpStatusCodeEnum::BAD_REQUEST->value);

        parent::prepareForValidation();
    }

    public function rules(): array
    {
        return parent::rules() + ['password' => ['required', 'string']];
    }
}
