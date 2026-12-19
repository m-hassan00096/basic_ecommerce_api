<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Users\UpdateUserStatusAction;
use App\Enums\UserStatus;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Users\UpdateUserStatusRequest;
use App\Http\Resources\Admin\Users\UserStatusResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

final class UpdateUserStatusController extends Controller
{
    public function __invoke(UpdateUserStatusRequest $request, User $user, UpdateUserStatusAction $action): JsonResponse
    {
        $staff = $action->execute($request->user(), $user, UserStatus::from((int) $request->validated('status')));

        return ApiResponse::success(new UserStatusResource($staff));
    }
}
