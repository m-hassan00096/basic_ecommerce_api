<?php

namespace App\Http\Requests\Clients;

use App\Enums\ClientStatus;
use Illuminate\Validation\Rule;

final class StoreClientRequest extends ClientFormRequest
{
    public function rules(): array
    {
        return $this->contactRules() + ['status' => ['sometimes', 'required', 'integer', Rule::enum(ClientStatus::class)]];
    }
}
