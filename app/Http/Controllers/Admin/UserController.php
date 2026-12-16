<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Users\ListUsersAction;
use App\Actions\Admin\Users\SaveUserAction;
use App\Enums\HttpStatusCodeEnum;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Users\IndexUserRequest;
use App\Http\Requests\Admin\Users\StoreUserRequest;
use App\Http\Requests\Admin\Users\UpdateUserRequest;
use App\Http\Resources\Admin\Users\UserListResource;
use App\Http\Resources\Admin\Users\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

final class UserController extends Controller
{
    public function index(IndexUserRequest $request, ListUsersAction $action): JsonResponse
    {
        return ApiResponse::success(UserListResource::collection($action->execute($request->validated())));
    }

    public function show(User $user): JsonResponse
    {
        return ApiResponse::success(new UserResource($user->load('roles')));
    }

    public function store(StoreUserRequest $request, SaveUserAction $action): JsonResponse
    {
        $user = $action->execute($request->user(), $request->validated());

        return ApiResponse::success(new UserResource($user), status: HttpStatusCodeEnum::CREATED);
    }

    public function update(UpdateUserRequest $request, User $user, SaveUserAction $action): JsonResponse
    {
        $user = $action->execute($request->user(), $request->validated(), $user);

        return ApiResponse::success(new UserResource($user));
    }
}
