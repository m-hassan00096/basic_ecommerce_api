<?php

namespace App\Http\Requests\Admin\Users;

use App\Enums\UserStatus;
use App\Services\Admin\Users\StaffAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class IndexUserRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'filter' => ['sometimes', 'array:status,role,search'],
            'filter.status' => ['sometimes', 'bail', 'required', 'integer', Rule::enum(UserStatus::class)],
            'filter.role' => ['sometimes', 'bail', 'required', 'integer', 'min:1', StaffAccess::roleRule()],
            'filter.search' => ['nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:2147483647'],
            'perPage' => ['sometimes', 'required', 'integer', 'min:1', 'max:100'],
            'sort' => ['missing'],
        ];
    }
}
