<?php

namespace App\Http\Requests\Clients;

final class RegisterRequest extends ClientFormRequest
{
    public function rules(): array
    {
        return $this->contactRules(registration: true) + ['status' => ['missing']];
    }
}
