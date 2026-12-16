<?php

namespace App\Http\Requests\Admin\Users;

final class UpdateUserRequest extends UserFormRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'status' => ['missing'],
            'password' => ['missing'],
        ];
    }
}
