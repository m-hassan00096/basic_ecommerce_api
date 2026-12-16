<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Actions\Admin\Auth\ForgotPasswordAction;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\ForgotPasswordRequest;
use Illuminate\Http\JsonResponse;

final class ForgotPasswordController extends Controller
{
    public function __invoke(ForgotPasswordRequest $request, ForgotPasswordAction $action): JsonResponse
    {
        $action->execute($request->validated('email'));

        $response = ApiResponse::success(message: __('recovery.requested'));

        // A client can finish reading before deferred SMTP work, even on a close-delimited connection.
        return $response->header('Content-Length', (string) strlen($response->getContent()));
    }
}
