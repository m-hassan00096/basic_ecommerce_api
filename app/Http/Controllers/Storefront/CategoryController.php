<?php

namespace App\Http\Controllers\Storefront;

use App\Actions\Categories\ListCategoriesAction;
use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Categories\IndexCategoryRequest;
use App\Http\Resources\Categories\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;

final class CategoryController extends Controller
{
    public function index(IndexCategoryRequest $request, ListCategoriesAction $action): JsonResponse
    {
        $page = $action->execute($request->validated(), storefront: true);

        return ApiResponse::success(CategoryResource::collection($page));
    }

    public function show(string $slug): JsonResponse
    {
        $category = Category::visible()->where('slug', $slug)
            ->with(['subcategories' => fn ($children) => $children->where('is_active', true)->orderBy('id')])
            ->firstOrFail();

        return ApiResponse::success(new CategoryResource($category));
    }
}
