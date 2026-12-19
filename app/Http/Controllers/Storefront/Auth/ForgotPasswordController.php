<?php

namespace App\Http\Controllers\Storefront\Auth;

use App\Actions\Clients\SendClientCodeAction;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\EmailRequest;
use Illuminate\Http\JsonResponse;

final class ForgotPasswordController extends Controller
{
    public function __invoke(EmailRequest $request, SendClientCodeAction $action): JsonResponse
    {
        $action->recover($request->validated('email'));

        $response = ApiResponse::success(message: __('clients.sent'));

        return $response->header('Content-Length', (string) strlen($response->getContent()));
    }
}
