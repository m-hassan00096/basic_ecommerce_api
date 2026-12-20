<?php

namespace App\Http\Controllers\Storefront\Auth;

use App\Actions\Clients\LoginClientAction;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\LoginRequest;
use App\Http\Resources\Clients\ClientListResource;
use Illuminate\Http\JsonResponse;

final class LoginController extends Controller
{
    public function __invoke(LoginRequest $request, LoginClientAction $action): JsonResponse
    {
        $client = $action->execute($request->validated());

        return ApiResponse::success(new ClientListResource($client));
    }
}
