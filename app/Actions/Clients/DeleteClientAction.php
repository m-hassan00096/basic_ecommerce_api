<?php

namespace App\Actions\Clients;

use App\Enums\ClientStatus;
use App\Models\Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class DeleteClientAction
{
    public function execute(Client $client): void
    {
        DB::transaction(function () use ($client): void {
            $current = $client->locked();
            if ($current->status === ClientStatus::Suspended) {
                throw ValidationException::withMessages(['status' => [__('clients.suspended')]]);
            }

            // The orders module lands later. Count every linked order, including historical rows.
            if (Schema::hasTable('orders') && DB::table('orders')->where('client_id', $current->id)->exists()) {
                throw ValidationException::withMessages(['client' => [__('clients.orders')]]);
            }

            $current->revokeAccess();
            $current->save();
            $current->delete();
        }, 3);
    }
}
