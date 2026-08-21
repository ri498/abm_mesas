<?php

namespace Database\Factories;

use App\Models\Mesa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mesa>
 */
class MesaFactory extends Factory
{
    protected $model = Mesa::class;

    public function definition(): array
    {
        return [
            'ubicacion' => fake()->randomElement(['A', 'B', 'C', 'D']),
            'numero' => fake()->unique()->numberBetween(1, 100000),
            'capacidad' => fake()->numberBetween(2, 8),
        ];
    }
}
