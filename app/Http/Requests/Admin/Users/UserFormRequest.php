<?php

namespace App\Http\Requests\Admin\Users;

use App\Models\User;
use App\Services\Admin\Users\StaffAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

abstract class UserFormRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        $email = Rule::unique(User::class, 'email');
        if ($this->route('user') instanceof User) {
            $email->ignore($this->route('user'));
        }

        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['bail', 'required', 'string', 'email', 'max:255', $email],
            'roleId' => ['bail', 'required', 'integer', 'min:1', StaffAccess::roleRule()],
            'avatar' => ['bail', 'nullable', 'file', 'max:5120', 'image', 'mimes:png,jpg,jpeg,webp',
                'extensions:png,jpg,jpeg,webp', 'dimensions:min_width=1,min_height=1'],
            'roles' => ['missing'],
            'role' => ['missing'],
            'permissions' => ['missing'],
            'permissionIds' => ['missing'],
        ];
    }
}
