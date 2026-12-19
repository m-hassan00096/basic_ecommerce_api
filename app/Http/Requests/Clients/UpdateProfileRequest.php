<?php

namespace App\Http\Requests\Clients;

final class UpdateProfileRequest extends ClientFormRequest
{
    public function rules(): array
    {
        return $this->contactRules($this->user()) + [
            'status' => ['missing'], 'role' => ['missing'], 'currentPassword' => ['sometimes', 'string'],
        ];
    }
}
