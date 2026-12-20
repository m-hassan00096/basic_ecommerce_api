<?php

namespace App\Actions\Categories;

use App\Enums\HttpStatusCodeEnum;
use App\Models\Category;
use App\Services\Categories\CategoryImages;
use App\Services\Categories\CategorySlug;
use App\Services\Categories\CategoryUsage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SaveCategoryAction
{
    public function __construct(
        private readonly CategoryImages $images,
        private readonly CategorySlug $slugs,
        private readonly CategoryUsage $usage,
    ) {}

    public function execute(array $data, ?Category $target = null, ?Category $parent = null): Category
    {
        $uploads = [];
        try {
            if (isset($data['image'])) {
                $data['image'] = $this->images->store($data['image'], $uploads);
            }
            foreach ($data['subcategories'] ?? [] as $index => $child) {
                if (isset($child['image'])) {
                    $data['subcategories'][$index]['image'] = $this->images->store($child['image'], $uploads);
                }
            }

            return DB::transaction(function () use ($data, $target, $parent): Category {
                if ($parent) {
                    return $this->saveChild($parent, $target, $data);
                }

                $root = $target ? Category::roots()->lockForUpdate()->findOrFail($target->id) : new Category;
                if ($root->exists && $root->is_active && isset($data['isActive']) && ! $data['isActive']) {
                    $this->usage->assertCanHide($root);
                }
                $this->save($root, $data);
                if (! $target) {
                    foreach ($data['subcategories'] ?? [] as $index => $child) {
                        $this->save($root->subcategories()->make(), $child, "subcategories.$index.name");
                    }
                }

                return $root->load(['subcategories' => fn ($children) => $children->orderBy('id')]);
            }, 3);
        } catch (Throwable $exception) {
            foreach ($uploads as $path) {
                $this->images->discard($path);
            }

            throw $exception;
        }
    }

    private function saveChild(Category $parent, ?Category $target, array $data): Category
    {
        $destinationId = (int) ($data['parentId'] ?? $parent->id);
        $roots = Category::roots()->whereKey([$parent->id, $destinationId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $source = $roots->get($parent->id);
        $destination = $roots->get($destinationId);
        abort_unless($source && $destination, HttpStatusCodeEnum::NOT_FOUND->value);

        $child = $target ? $source->subcategories()->lockForUpdate()->findOrFail($target->id) : new Category;
        $willBeActive = (bool) ($data['isActive'] ?? $child->is_active);
        $deactivating = $child->is_active && ! $willBeActive;
        $movingToHiddenRoot = $destinationId !== $parent->id && ! $destination->is_active;
        if ($child->exists && ($deactivating || $movingToHiddenRoot)) {
            $this->usage->assertCanHide($child);
        }
        $child->parent_id = $destinationId;
        $this->save($child, $data);

        return $child;
    }

    private function save(Category $category, array $data, string $field = 'name'): void
    {
        $category->name = $data['name'];
        if (array_key_exists('description', $data)) {
            $category->description = $data['description'];
        }
        $category->is_active = (bool) ($data['isActive'] ?? $category->is_active);
        if (array_key_exists('image', $data)) {
            $old = $category->image;
            $category->image = $data['image'];
            if ($old) {
                DB::afterCommit(fn () => $this->images->discard($old));
            }
        }

        for ($attempt = 0; $attempt < 3; $attempt++) {
            if (! $category->exists) {
                $category->slug = $this->slugs->generate($category->name, retry: $attempt > 0);
            }
            try {
                $category->save();

                return;
            } catch (UniqueConstraintViolationException) {
                // A concurrent insert under a different root can claim just the slug.
                if ($category->exists || $attempt === 2 || $this->nameTaken($category)) {
                    throw ValidationException::withMessages([$field => [__('categories.duplicate')]]);
                }
            }
        }
    }

    private function nameTaken(Category $category): bool
    {
        return Category::where('sibling_group', $category->parent_id ?? 0)
            ->whereRaw('name_key = LOWER(?)', [$category->name])
            ->lockForUpdate()->first(['id']) !== null;
    }
}
