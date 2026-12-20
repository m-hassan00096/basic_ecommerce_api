<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Category> */
final class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->bothify('Category ????-####'),
            'slug' => fn (array $attributes): string => Str::slug($attributes['name'], '-', null).'-'.fake()->unique()->numberBetween(1, 10000000),
        ];
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }
}
