<?php

namespace Database\Factories;

use App\Domain\Master\Enums\ItemType;
use App\Domain\Master\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Category> */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    public function definition(): array
    {
        return ['code' => fake()->unique()->bothify('KAT-####'), 'name' => fake()->words(2, true), 'type' => ItemType::Goods, 'is_active' => true];
    }
}
