<?php

namespace App\Http\Requests\Clients;

use App\Enums\ClientStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class IndexClientRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'filter' => ['sometimes', 'array:status,search'],
            'filter.status' => ['sometimes', 'bail', 'required', 'integer', Rule::enum(ClientStatus::class)],
            'filter.search' => ['nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:2147483647'],
            'perPage' => ['sometimes', 'required', 'integer', 'min:1', 'max:100'],
            'sort' => ['missing'],
        ];
    }
}
