<?php

namespace App\Http\Resources\Clients;

use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Client */
class ClientListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'phone' => $this->phone,
            'email' => $this->email, 'status' => $this->status->value,
        ];
    }
}
