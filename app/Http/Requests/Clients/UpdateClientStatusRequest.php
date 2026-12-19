<?php

namespace App\Http\Requests\Clients;

use App\Enums\ClientStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateClientStatusRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'integer', Rule::enum(ClientStatus::class)],
            'name' => ['missing'], 'email' => ['missing'], 'phone' => ['missing'], 'password' => ['missing'],
        ];
    }
}
