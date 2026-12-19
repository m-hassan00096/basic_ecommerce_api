<?php

namespace App\Http\Resources\Clients;

use Illuminate\Http\Request;

final class ClientResource extends ClientListResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + ['hasAccount' => $this->resource->hasAccount()];
    }
}
