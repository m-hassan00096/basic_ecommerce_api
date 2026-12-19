<?php

namespace App\Http\Controllers\Storefront\Auth;

use App\Actions\Clients\ResetClientPasswordAction;
use App\Enums\HttpStatusCodeEnum;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\ResetPasswordRequest;
use Illuminate\Http\Response;

final class ResetPasswordController extends Controller
{
    public function __invoke(ResetPasswordRequest $request, ResetClientPasswordAction $action): Response
    {
        $action->execute($request->validated());

        return ApiResponse::success(status: HttpStatusCodeEnum::NO_CONTENT);
    }
}
