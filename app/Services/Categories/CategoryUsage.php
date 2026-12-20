<?php

namespace App\Services\Categories;

use App\Exceptions\CategoryConflict;
use App\Models\Category;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class CategoryUsage
{
    /** Lock the selected pair inside the product write transaction, in parent-first order. */
    public function lockForProduct(int $categoryId, int $subcategoryId, bool $active): Category
    {
        $parent = Category::roots()->lockForUpdate()->find($categoryId);
        $child = $parent?->subcategories()->lockForUpdate()->find($subcategoryId);
        if (! $child) {
            throw ValidationException::withMessages(['subcategoryId' => [__('categories.unavailable')]]);
        }
        if ($active && (! $parent->is_active || ! $child->is_active)) {
            throw new CategoryConflict(__('categories.inactive'));
        }

        return $child;
    }

    public function assertCanHide(Category $category): void
    {
        $count = $this->products($category)?->where('is_active', true)->count() ?? 0;
        if ($count > 0) {
            throw new CategoryConflict(__('categories.active_products'), ['activeProductsCount' => $count]);
        }
    }

    public function assertCanDelete(Category $category): void
    {
        $children = $category->subcategories()->count();
        $products = $this->products($category)?->count() ?? 0;
        if ($children > 0 || $products > 0) {
            throw new CategoryConflict(__('categories.in_use'), [
                'subcategoriesCount' => $children,
                'productsCount' => $products,
            ]);
        }
    }

    /** The products migration belongs to the next catalog phase. */
    private function products(Category $category): ?Builder
    {
        if (! Schema::hasTable('products')) {
            return null;
        }

        $products = DB::table('products');
        if ($category->parent_id !== null) {
            return $products->where('subcategory_id', $category->id);
        }

        return $products->whereIn('subcategory_id', $category->subcategories()->select('id')->toBase());
    }
}
