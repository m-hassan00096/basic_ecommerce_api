<?php

namespace App\Http\Requests\Clients;

use App\Models\Client;
use App\Services\Clients\ClientPhone;
use Illuminate\Validation\Rule;

abstract class ClientFormRequest extends EmailRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (is_string($this->input('phone'))) {
            $this->merge(['phone' => ClientPhone::normalize($this->input('phone'))]);
        }
    }

    protected function contactRules(?Client $client = null, bool $registration = false): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['bail', 'required', 'string', 'regex:/^\+[1-9][0-9]{6,14}$/D'],
            'email' => ['bail', $registration || $client?->hasAccount() ? 'required' : 'nullable', 'string', 'email', 'max:255'],
            'password' => ['missing'],
            'emailVerifiedAt' => ['missing'],
            'clientId' => ['missing'],
            'hasAccount' => ['missing'],
        ];

        if (! $registration) {
            foreach (['phone', 'email'] as $field) {
                $unique = Rule::unique('clients', $field)->withoutTrashed();
                $rules[$field][] = $client ? $unique->ignore($client) : $unique;
            }
        }

        return $rules;
    }
}
