<?php

namespace App\Http\Requests\Clients;

final class UpdateClientRequest extends ClientFormRequest
{
    public function rules(): array
    {
        return $this->contactRules($this->route('client')) + ['status' => ['missing']];
    }
}
