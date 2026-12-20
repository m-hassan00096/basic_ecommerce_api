<?php

namespace App\Http\Controllers\Storefront\Auth;

use App\Actions\Clients\SendClientCodeAction;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\RegisterRequest;
use Illuminate\Http\JsonResponse;

final class RegisterController extends Controller
{
    public function __invoke(RegisterRequest $request, SendClientCodeAction $action): JsonResponse
    {
        $action->register($request->validated());

        $response = ApiResponse::success(message: __('clients.sent'));

        return $response->header('Content-Length', (string) strlen($response->getContent()));
    }
}
