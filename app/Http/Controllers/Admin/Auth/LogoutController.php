<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Actions\Admin\Auth\LogoutAction;
use App\Enums\HttpStatusCodeEnum;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class LogoutController extends Controller
{
    public function __invoke(Request $request, LogoutAction $action): Response
    {
        $action->execute($request->session());

        return ApiResponse::success(status: HttpStatusCodeEnum::NO_CONTENT);
    }
}
