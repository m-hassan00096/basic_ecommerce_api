<?php

namespace App\Http\Resources\Clients;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ClientAddressResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'governorate' => $this->governorate,
            'city' => $this->city,
            'address' => $this->address,
            'notes' => $this->notes,
            'isDefault' => $this->is_default,
        ];
    }
}
