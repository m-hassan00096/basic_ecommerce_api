<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Services\Clients\ClientSessions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class ChangeClientPasswordAction
{
    public function __construct(private readonly ClientSessions $sessions) {}

    public function execute(Client $client, array $data): void
    {
        $updated = DB::transaction(function () use ($client, $data): Client {
            $current = $client->locked();
            if (! Hash::check($data['currentPassword'], $current->password)) {
                throw ValidationException::withMessages(['currentPassword' => [__('recovery.current')]]);
            }
            $current->password = Hash::make($data['password']);
            $current->revokeAccess();
            $current->save();

            return $current;
        }, 3);

        $this->sessions->start($updated);
    }
}
