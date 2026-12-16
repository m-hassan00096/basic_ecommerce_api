<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\Auth\LoggedInUserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ProfileController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $staff = $request->user()->loadMissing(['roles.permissions', 'permissions']);

        return ApiResponse::success(new LoggedInUserResource($staff));
    }
}
