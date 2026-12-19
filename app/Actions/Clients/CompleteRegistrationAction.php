<?php

namespace App\Actions\Clients;

use App\Enums\ClientOtpPurpose;
use App\Enums\ClientStatus;
use App\Models\Client;
use App\Services\Clients\ClientChallenges;
use Illuminate\Support\Facades\Hash;
use stdClass;

final class CompleteRegistrationAction
{
    public function __construct(private readonly ClientChallenges $codes) {}

    public function execute(array $data): void
    {
        $purpose = ClientOtpPurpose::from($data['purpose'] ?? 'registration');
        $this->codes->consume($purpose, $data, function (stdClass $row) use ($data, $purpose): ?Client {
            if ($purpose === ClientOtpPurpose::Registration) {
                if (Client::where('phone', $row->phone)->orWhere('email', $row->email)->exists()) {
                    return null;
                }
                $client = new Client(['name' => $row->name, 'phone' => $row->phone]);
                $client->status = ClientStatus::Active;
            } else {
                $client = Client::lockForUpdate()->find($row->client_id);
                if ($client?->status !== ClientStatus::Active || $client->hasAccount()
                    || Client::where('email', $row->email)->whereKeyNot($client->id)->exists()) {
                    return null;
                }
                $client->revokeAccess();
            }

            $client->email = $row->email;
            $client->email_verified_at = now();
            $client->password = Hash::make($data['password']);
            $client->save();
            $this->codes->discardRegistrationsFor($client);

            return $client;
        });
    }
}
