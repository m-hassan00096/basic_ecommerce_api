<?php

namespace App\Http\Controllers\Storefront\Auth;

use App\Actions\Clients\ChangeClientPasswordAction;
use App\Enums\HttpStatusCodeEnum;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\ChangePasswordRequest;
use Illuminate\Http\Response;

final class ChangePasswordController extends Controller
{
    public function __invoke(ChangePasswordRequest $request, ChangeClientPasswordAction $action): Response
    {
        $action->execute($request->user(), $request->validated());

        return ApiResponse::success(status: HttpStatusCodeEnum::NO_CONTENT);
    }
}
