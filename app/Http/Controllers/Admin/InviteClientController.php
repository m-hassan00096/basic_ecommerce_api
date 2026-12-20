<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Clients\SendClientCodeAction;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\InviteClientRequest;
use App\Models\Client;
use Illuminate\Http\JsonResponse;

final class InviteClientController extends Controller
{
    public function __invoke(InviteClientRequest $request, Client $client, SendClientCodeAction $action): JsonResponse
    {
        $action->invite($client, $request->validated('email'));

        return ApiResponse::success(message: __('clients.sent'));
    }
}
