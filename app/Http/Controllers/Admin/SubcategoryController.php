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

final class SubcategoryController extends Controller
{
    public function index(IndexCategoryRequest $request, Category $category, ListCategoriesAction $action): JsonResponse
    {
        $page = $action->execute($request->validated(), $category);

        return ApiResponse::success(CategoryResource::collection($page));
    }

    public function show(Category $category, Category $subcategory): JsonResponse
    {
        return ApiResponse::success(new CategoryResource($subcategory));
    }

    public function store(SaveCategoryRequest $request, Category $category, SaveCategoryAction $action): JsonResponse
    {
        $child = $action->execute($request->validated(), parent: $category);

        return ApiResponse::success(new CategoryResource($child), status: HttpStatusCodeEnum::CREATED);
    }

    public function update(SaveCategoryRequest $request, Category $category, Category $subcategory, SaveCategoryAction $action): JsonResponse
    {
        $child = $action->execute($request->validated(), $subcategory, $category);

        return ApiResponse::success(new CategoryResource($child));
    }

    public function destroy(Category $category, Category $subcategory, DeleteCategoryAction $action): Response
    {
        $action->execute($subcategory, $category);

        return ApiResponse::success(status: HttpStatusCodeEnum::NO_CONTENT);
    }
}
