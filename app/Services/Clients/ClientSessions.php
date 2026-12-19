<?php

namespace App\Services\Clients;

use App\Models\Client;
use Illuminate\Support\Facades\Auth;

final class ClientSessions
{
    public function start(Client $client): void
    {
        $guard = Auth::guard('client');
        $guard->login($client);
        $guard->getSession()->put('client_version', $client->session_version);
    }

    public function logout(): void
    {
        $guard = Auth::guard('client');
        $guard->logoutCurrentDevice();
        $guard->getSession()->forget('client_version');
        $guard->getSession()->regenerate(true);
    }
}
