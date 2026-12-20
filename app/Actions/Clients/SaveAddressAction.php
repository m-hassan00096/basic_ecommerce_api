<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Models\ClientAddress;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class SaveAddressAction
{
    public function execute(Client $owner, array $data, ?int $id = null): ClientAddress
    {
        return DB::transaction(function () use ($owner, $data, $id): ClientAddress {
            $client = $owner->locked();
            $address = $id === null ? $client->addresses()->make() : $client->addresses()->findOrFail($id);
            $address->fill(Arr::only($data, ['governorate', 'city', 'address', 'notes']));

            $promote = ($data['isDefault'] ?? false) || (! $address->exists && ! $client->addresses()->exists());
            if ($promote && ! $address->is_default) {
                $client->addresses()->where('is_default', true)->update(['is_default' => false]);
            }

            $address->is_default = $promote || $address->is_default;
            $address->save();

            return $address;
        }, 3);
    }
}
