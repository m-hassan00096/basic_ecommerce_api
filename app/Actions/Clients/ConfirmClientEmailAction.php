<?php

namespace App\Actions\Clients;

use App\Enums\ClientOtpPurpose;
use App\Models\Client;
use App\Services\Clients\ClientChallenges;
use App\Services\Clients\ClientSessions;
use stdClass;

final class ConfirmClientEmailAction
{
    public function __construct(private readonly ClientChallenges $codes, private readonly ClientSessions $sessions) {}

    public function execute(Client $owner, array $data): Client
    {
        $updated = $this->codes->consume(ClientOtpPurpose::EmailChange, $data, function (stdClass $row) use ($owner): ?Client {
            $client = $owner->locked();
            if (! $client->canSignIn() || Client::where('email', $row->email)->exists()) {
                return null;
            }

            $client->email = $row->email;
            $client->email_verified_at = now();
            $client->revokeAccess();
            $client->save();
            $this->codes->discardRegistrationsFor($client);

            return $client;
        }, $owner->id);

        $this->sessions->start($updated);

        return $updated;
    }
}
