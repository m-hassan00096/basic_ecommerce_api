<?php

namespace App\Http\Requests\Clients;

use App\Models\Client;
use Illuminate\Foundation\Http\FormRequest;

final class AddressRequest extends FormRequest
{
    public function owner(): Client
    {
        if ($this->routeIs('admin.*')) {
            return Client::findOrFail($this->route('client'));
        }

        return $this->user();
    }

    public function addressId(): ?int
    {
        return $this->route('address') === null ? null : (int) $this->route('address');
    }

    public function rules(): array
    {
        $ownership = ['clientId' => ['missing'], 'client_id' => ['missing']];
        if ($this->isMethod('GET') || $this->isMethod('DELETE') || $this->routeIs('*.default')) {
            return $ownership;
        }

        return $ownership + [
            'governorate' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
            'isDefault' => ['sometimes', 'boolean'],
        ];
    }
}
