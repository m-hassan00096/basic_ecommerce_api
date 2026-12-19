<?php

namespace App\Actions\Clients;

use App\Enums\ClientOtpPurpose;
use App\Models\Client;
use App\Services\Clients\ClientChallenges;
use Illuminate\Support\Facades\Hash;
use stdClass;

final class ResetClientPasswordAction
{
    public function __construct(private readonly ClientChallenges $codes) {}

    public function execute(array $data): void
    {
        $this->codes->consume(ClientOtpPurpose::Recovery, $data, function (stdClass $row) use ($data): ?Client {
            $client = Client::lockForUpdate()->find($row->client_id);
            if (! $client?->canSignIn() || $client->email !== $row->email) {
                return null;
            }
            $client->password = Hash::make($data['password']);
            $client->revokeAccess();
            $client->save();

            return $client;
        });
    }
}
