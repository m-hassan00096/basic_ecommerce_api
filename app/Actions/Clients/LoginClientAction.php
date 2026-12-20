<?php

namespace App\Actions\Clients;

use App\Models\Client;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class LoginClientAction
{
    public function execute(array $credentials): Client
    {
        $guard = Auth::guard('client');
        if (! $guard->attemptWhen($credentials, fn (Client $client): bool => $client->canSignIn())) {
            throw ValidationException::withMessages(['email' => [__('auth.failed')]]);
        }

        $client = $guard->user();
        $guard->getSession()->put('client_version', $client->session_version);

        return $client;
    }
}
