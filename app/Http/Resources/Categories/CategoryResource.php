<?php

namespace App\Http\Resources\Categories;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin Category */
final class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'parentId' => $this->parent_id,
            'description' => $this->description,
            'isActive' => $this->is_active,
            'imageUrl' => $this->image ? Storage::disk('public')->url($this->image) : null,
            'subcategories' => self::collection($this->whenLoaded('subcategories')),
        ];
    }
}
