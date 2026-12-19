<?php

namespace App\Actions\Clients;

use App\Enums\ClientStatus;
use App\Models\Client;
use Illuminate\Support\Facades\DB;

final class SetClientStatusAction
{
    public function execute(Client $client, ClientStatus $status): Client
    {
        return DB::transaction(function () use ($client, $status): Client {
            $current = $client->locked();
            if ($status !== $current->status) {
                $current->status = $status;
                $current->revokeAccess();
                $current->save();
            }

            return $current;
        }, 3);
    }
}
