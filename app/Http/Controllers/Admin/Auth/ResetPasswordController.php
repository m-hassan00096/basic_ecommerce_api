<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Actions\Admin\Auth\ResetPasswordAction;
use App\Enums\HttpStatusCodeEnum;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\ResetPasswordRequest;
use Illuminate\Http\Response;

final class ResetPasswordController extends Controller
{
    public function __invoke(ResetPasswordRequest $request, ResetPasswordAction $action): Response
    {
        $action->execute($request->validated(), $request->hasSession() ? $request->session() : null);

        return ApiResponse::success(status: HttpStatusCodeEnum::NO_CONTENT);
    }
}
