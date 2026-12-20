<?php

namespace App\Actions\Categories;

use App\Models\Category;
use App\Services\Categories\CategoryImages;
use App\Services\Categories\CategoryUsage;
use Illuminate\Support\Facades\DB;

final class DeleteCategoryAction
{
    public function __construct(private readonly CategoryUsage $usage, private readonly CategoryImages $images) {}

    public function execute(Category $target, ?Category $parent = null): void
    {
        DB::transaction(function () use ($target, $parent): void {
            $root = Category::roots()->lockForUpdate()->findOrFail($parent?->id ?? $target->id);
            $category = $parent ? $root->subcategories()->lockForUpdate()->findOrFail($target->id) : $root;
            $this->usage->assertCanDelete($category);
            $category->delete();
            if ($category->image) {
                DB::afterCommit(fn () => $this->images->discard($category->image));
            }
        }, 3);
    }
}
