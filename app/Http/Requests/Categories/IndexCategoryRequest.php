<?php

namespace App\Http\Requests\Categories;

use Illuminate\Foundation\Http\FormRequest;

final class IndexCategoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'filter' => ['sometimes', 'array:search'],
            'filter.search' => ['nullable', 'string', 'max:150'],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:2147483647'],
            'perPage' => ['sometimes', 'required', 'integer', 'min:1', 'max:100'],
            'sort' => ['missing'],
        ];
    }
}
