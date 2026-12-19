<?php

namespace App\Http\Middleware;

use App\Enums\HttpStatusCodeEnum;
use App\Models\Client;
use App\Services\Clients\ClientSessions;
use Closure;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnsureClientSession implements AuthenticatesRequests
{
    public function __construct(private readonly ClientSessions $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->hasSession(), HttpStatusCodeEnum::UNAUTHORIZED->value);
        $client = Auth::guard('client')->user();
        abort_unless($client instanceof Client, HttpStatusCodeEnum::UNAUTHORIZED->value);

        if (! $client->canSignIn() || $request->session()->get('client_version') !== $client->session_version) {
            $this->sessions->logout();
            abort(HttpStatusCodeEnum::UNAUTHORIZED->value);
        }

        // Database session user_id is reserved for staff. Resolve the customer only on this request.
        $request->setUserResolver(fn (?string $guard = null) => $guard ? Auth::guard($guard)->user() : $client);

        return $next($request);
    }
}
