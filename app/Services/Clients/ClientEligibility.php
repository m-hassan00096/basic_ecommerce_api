<?php

namespace App\Services\Clients;

use App\Enums\ClientStatus;
use App\Models\Client;
use Illuminate\Validation\ValidationException;

final class ClientEligibility
{
    /** Check inside the order transaction, before reserving inventory or initiating payment. */
    public function checkGuestPhone(string $phone): void
    {
        $client = Client::where('phone', ClientPhone::normalize($phone))->lockForUpdate()->first();
        if ($client?->status === ClientStatus::Suspended) {
            throw ValidationException::withMessages(['phone' => [__('clients.checkout')]]);
        }
    }
}
