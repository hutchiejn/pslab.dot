<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

class PlanFactory extends Factory
{
    protected $model = Plan::class;

    public function definition()
    {
        return [
            'name' => $this->faker->words(2, true),
            'short_description' => $this->faker->sentence(),
            'interval' => $this->faker->randomElement([1, 2]), // 1 = monthly, 2 = yearly
            'price' => $this->faker->randomFloat(2, 10, 100),
            'scripts' => [],
            'advertisements' => $this->faker->boolean(),
            'custom_features' => null,
            'is_free' => false,
            'is_featured' => false,
        ];
    }

    public function free()
    {
        return $this->state(function (array $attributes) {
            return [
                'is_free' => true,
                'price' => 0,
            ];
        });
    }

    public function featured()
    {
        return $this->state(function (array $attributes) {
            return [
                'is_featured' => true,
            ];
        });
    }
}