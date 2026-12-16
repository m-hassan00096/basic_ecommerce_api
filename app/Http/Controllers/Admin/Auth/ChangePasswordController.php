<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Actions\Admin\Auth\ChangePasswordAction;
use App\Enums\HttpStatusCodeEnum;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\ChangePasswordRequest;
use Illuminate\Http\Response;

final class ChangePasswordController extends Controller
{
    public function __invoke(ChangePasswordRequest $request, ChangePasswordAction $action): Response
    {
        $action->execute($request->user(), $request->validated(), $request->session());

        return ApiResponse::success(status: HttpStatusCodeEnum::NO_CONTENT);
    }
}
