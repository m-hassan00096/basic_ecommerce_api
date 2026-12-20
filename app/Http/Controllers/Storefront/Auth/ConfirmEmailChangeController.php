<?php

namespace App\Http\Controllers\Storefront\Auth;

use App\Actions\Clients\ConfirmClientEmailAction;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\OtpRequest;
use App\Http\Resources\Clients\ClientListResource;
use Illuminate\Http\JsonResponse;

final class ConfirmEmailChangeController extends Controller
{
    public function __invoke(OtpRequest $request, ConfirmClientEmailAction $action): JsonResponse
    {
        $client = $action->execute($request->user(), $request->validated());

        return ApiResponse::success(new ClientListResource($client));
    }
}
