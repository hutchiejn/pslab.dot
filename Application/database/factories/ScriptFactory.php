<?php

namespace Database\Factories;

use App\Models\Script;
use Illuminate\Database\Eloquent\Factories\Factory;

class ScriptFactory extends Factory
{
    protected $model = Script::class;

    public function definition()
    {
        return [
            'name' => $this->faker->words(3, true),
            'category_id' => \App\Models\ScriptCategory::factory(),
            'type' => $this->faker->randomElement(['indicator', 'strategy']),
            'slug' => $this->faker->slug(),
            'short_description' => $this->faker->sentence(),
            'description' => $this->faker->paragraph(),
            'thumbnail' => null,
            'preview_image' => null,
            'screenshots' => null,
            'instrument' => $this->faker->word(),
            'backtesting_info' => null,
            'chart_url' => $this->faker->url(),
            'is_paid' => $this->faker->boolean(),
            'features' => null,
            'performance_summary' => null,
            'settings' => null,
            'coins' => null,
        ];
    }

    public function indicator()
    {
        return $this->state(function (array $attributes) {
            return [
                'type' => 'indicator',
            ];
        });
    }

    public function strategy()
    {
        return $this->state(function (array $attributes) {
            return [
                'type' => 'strategy',
            ];
        });
    }

    public function paid()
    {
        return $this->state(function (array $attributes) {
            return [
                'is_paid' => true,
            ];
        });
    }

    public function free()
    {
        return $this->state(function (array $attributes) {
            return [
                'is_paid' => false,
            ];
        });
    }
}