<?php

namespace App\Http\Requests\Admin\Users;

use App\Enums\UserStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateUserStatusRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'integer', Rule::enum(UserStatus::class)],
            'name' => ['missing'],
            'email' => ['missing'],
            'password' => ['missing'],
            'avatar' => ['missing'],
            'roleId' => ['missing'],
            'permissions' => ['missing'],
        ];
    }
}
