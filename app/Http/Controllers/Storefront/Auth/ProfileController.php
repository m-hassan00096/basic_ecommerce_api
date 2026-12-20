<?php

namespace App\Http\Controllers\Storefront\Auth;

use App\Actions\Clients\SaveClientAction;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\UpdateProfileRequest;
use App\Http\Resources\Clients\ClientListResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(new ClientListResource($request->user()));
    }

    public function update(UpdateProfileRequest $request, SaveClientAction $action): JsonResponse
    {
        $client = $action->execute($request->validated(), $request->user(), selfService: true);
        $pending = $client->email !== $request->validated('email');

        return ApiResponse::success(new ClientListResource($client), $pending ? __('clients.email_pending') : null);
    }
}
