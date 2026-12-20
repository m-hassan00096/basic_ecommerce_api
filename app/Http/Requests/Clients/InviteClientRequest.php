<?php

namespace App\Http\Requests\Clients;

final class InviteClientRequest extends EmailRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasRole('admin');
    }

    public function rules(): array
    {
        return parent::rules() + ['ownershipConfirmed' => ['required', 'accepted']];
    }
}
