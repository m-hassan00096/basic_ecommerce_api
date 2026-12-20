<?php

namespace App\Services\Categories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class CategorySlug
{
    public function generate(string $name, bool $retry = false): string
    {
        $base = Str::slug($name, '-', null);
        if ($base === '') {
            $base = 'category';
        }

        $candidate = $base;
        $suffix = 2;
        while (Category::where('slug', $candidate)
            ->when($retry, fn (Builder $query) => $query->lockForUpdate())
            ->first(['id'])) {
            $candidate = $base.'-'.$suffix++;
        }

        return $candidate;
    }
}
