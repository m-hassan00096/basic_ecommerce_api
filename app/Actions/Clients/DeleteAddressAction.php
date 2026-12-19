<?php

namespace App\Actions\Clients;

use App\Models\Client;
use Illuminate\Support\Facades\DB;

final class DeleteAddressAction
{
    public function execute(Client $owner, int $id): void
    {
        DB::transaction(function () use ($owner, $id): void {
            $client = $owner->locked();
            $address = $client->addresses()->findOrFail($id);
            $address->delete();

            if ($address->is_default) {
                $client->addresses()->oldest('id')->first()?->forceFill(['is_default' => true])->save();
            }
        }, 3);
    }
}
