<?php

namespace App\Http\Requests\Admin\Auth;

use App\Enums\HttpStatusCodeEnum;

final class LoginRequest extends StaffEmailRequest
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
