<?php

namespace Database\Factories;

use App\Domain\Administration\Models\Division;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Division> */
class DivisionFactory extends Factory
{
    protected $model = Division::class;

    public function definition(): array
    {
        return ['code' => fake()->unique()->bothify('DIV-####'), 'name' => fake()->words(2, true), 'is_active' => true];
    }
}
