<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Actions\Admin\Auth\LoginAction;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\LoginRequest;
use App\Http\Resources\Admin\Auth\LoggedInUserResource;
use Illuminate\Http\JsonResponse;

final class LoginController extends Controller
{
    public function __invoke(LoginRequest $request, LoginAction $action): JsonResponse
    {
        $staff = $action->execute($request->validated());

        return ApiResponse::success(new LoggedInUserResource($staff));
    }
}
