<?php

namespace App\Actions\Categories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

final class ListCategoriesAction
{
    public function execute(array $input, ?Category $parent = null, bool $storefront = false): LengthAwarePaginator
    {
        $search = trim($input['filter']['search'] ?? '');
        $base = $parent ? $parent->subcategories()->getQuery() : Category::roots();
        if ($storefront) {
            $base->where('is_active', true);
        }

        $query = QueryBuilder::for($base, new Request($input))->allowedFilters([
            AllowedFilter::callback('search', function (Builder $query) use ($search, $parent, $storefront): void {
                if ($search === '') {
                    return;
                }
                $query->where(function (Builder $names) use ($search, $parent, $storefront): void {
                    $names->matchingName($search);
                    if (! $parent) {
                        $names->orWhereHas('subcategories', fn (Builder $children) => $children
                            ->when($storefront, fn (Builder $visible) => $visible->where('is_active', true))
                            ->matchingName($search));
                    }
                });
            }),
        ]);

        if (! $parent) {
            $query->with(['subcategories' => function ($children) use ($storefront, $search): void {
                $children->orderBy('id');
                if ($storefront) {
                    $children->where('is_active', true);
                }
                if ($search !== '') {
                    $children->where(fn (Builder $matches) => $matches->matchingName($search)
                        ->orWhereHas('parent', fn (Builder $root) => $root->matchingName($search)));
                }
            }]);
        }

        return $query->orderByDesc('id')->paginate(
            (int) ($input['perPage'] ?? 20), page: (int) ($input['page'] ?? 1)
        )->appends($input);
    }
}
