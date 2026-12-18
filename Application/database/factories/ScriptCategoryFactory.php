<?php

namespace Database\Factories;

use App\Models\ScriptCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

class ScriptCategoryFactory extends Factory
{
    protected $model = ScriptCategory::class;

    public function definition(): array
    {
        return ['name' => $this->faker->unique()->words(3, true)];
    }
}
