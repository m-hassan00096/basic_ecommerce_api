<?php

namespace App\Http\Requests\Admin\Users;

use App\Enums\UserStatus;
use App\Http\Requests\Admin\ValidatesNewPassword;
use Illuminate\Validation\Rule;

final class StoreUserRequest extends UserFormRequest
{
    use ValidatesNewPassword;

    public function rules(): array
    {
        return parent::rules() + [
            'password' => $this->passwordRules(),
            'status' => ['required', 'integer', Rule::enum(UserStatus::class)],
        ];
    }
}
