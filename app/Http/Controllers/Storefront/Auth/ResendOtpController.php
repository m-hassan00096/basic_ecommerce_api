<?php

namespace App\Http\Controllers\Storefront\Auth;

use App\Actions\Clients\SendClientCodeAction;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\ResendOtpRequest;
use Illuminate\Http\JsonResponse;

final class ResendOtpController extends Controller
{
    public function __invoke(ResendOtpRequest $request, SendClientCodeAction $action): JsonResponse
    {
        $action->resend($request->validated());

        $response = ApiResponse::success(message: __('clients.sent'));

        return $response->header('Content-Length', (string) strlen($response->getContent()));
    }
}
