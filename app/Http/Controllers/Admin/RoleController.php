<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Users\ListRolesAction;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AccessLabelResource;
use Illuminate\Http\JsonResponse;

final class RoleController extends Controller
{
    public function index(ListRolesAction $action): JsonResponse
    {
        return ApiResponse::success(AccessLabelResource::collection($action->execute()));
    }
}
