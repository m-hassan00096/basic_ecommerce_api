<?php

namespace App\Http\Requests\Categories;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveCategoryRequest extends FormRequest
{
    public function rules(): array
    {
        $move = $this->routeIs('admin.categories.subcategories.update');
        $rules = $this->fields() + [
            'parentId' => $move
                ? ['sometimes', 'bail', 'required', 'integer', 'min:1', Rule::exists('categories', 'id')->whereNull('parent_id')]
                : ['missing'],
            'slug' => ['missing'],
            'parent_id' => ['missing'],
            'is_active' => ['missing'],
            'sortOrder' => ['missing'],
            'sort_order' => ['missing'],
        ];

        if (! $this->routeIs('admin.categories.store')) {
            return $rules + ['subcategories' => ['missing']];
        }

        $rules['subcategories'] = ['sometimes', 'array', 'list'];
        $rules['subcategories.*'] = ['array:name,description,image,isActive'];
        foreach ($this->fields() as $field => $fieldRules) {
            $rules['subcategories.*.'.$field] = $fieldRules;
        }
        $rules['subcategories.*.name'][] = 'distinct:ignore_case';

        return $rules;
    }

    private function fields(): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:10000'],
            'image' => ['bail', 'nullable', 'file', 'max:5120', 'image', 'mimes:png,jpg,jpeg,webp',
                'extensions:png,jpg,jpeg,webp', 'dimensions:min_width=1,min_height=1'],
            'isActive' => ['sometimes', 'boolean'],
        ];
    }
}
