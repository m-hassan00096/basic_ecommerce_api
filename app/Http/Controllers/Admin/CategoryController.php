<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Categories\DeleteCategoryAction;
use App\Actions\Categories\ListCategoriesAction;
use App\Actions\Categories\SaveCategoryAction;
use App\Enums\HttpStatusCodeEnum;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Categories\IndexCategoryRequest;
use App\Http\Requests\Categories\SaveCategoryRequest;
use App\Http\Resources\Categories\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final class CategoryController extends Controller
{
    public function index(IndexCategoryRequest $request, ListCategoriesAction $action): JsonResponse
    {
        return ApiResponse::success(CategoryResource::collection($action->execute($request->validated())));
    }

    public function show(Category $category): JsonResponse
    {
        $category->load(['subcategories' => fn ($children) => $children->orderBy('id')]);

        return ApiResponse::success(new CategoryResource($category));
    }

    public function store(SaveCategoryRequest $request, SaveCategoryAction $action): JsonResponse
    {
        $category = $action->execute($request->validated());

        return ApiResponse::success(new CategoryResource($category), status: HttpStatusCodeEnum::CREATED);
    }

    public function update(SaveCategoryRequest $request, Category $category, SaveCategoryAction $action): JsonResponse
    {
        return ApiResponse::success(new CategoryResource($action->execute($request->validated(), $category)));
    }

    public function destroy(Category $category, DeleteCategoryAction $action): Response
    {
        $action->execute($category);

        return ApiResponse::success(status: HttpStatusCodeEnum::NO_CONTENT);
    }
}
