<?php

namespace Database\Factories;

use App\Models\Reserva;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reserva>
 */
class ReservaFactory extends Factory
{
    protected $model = Reserva::class;

    public function definition(): array
    {
        $fecha = fake()->dateTimeBetween('+1 day', '+30 days')->format('Y-m-d');
        $inicio = $fecha.' 20:00:00';

        return [
            'user_id' => User::factory(),
            'fecha' => $fecha,
            'inicio' => $inicio,
            'fin' => date('Y-m-d H:i:s', strtotime($inicio.' +2 hours')),
            'cantidad_personas' => fake()->numberBetween(2, 6),
            'ubicacion' => fake()->randomElement(['A', 'B', 'C', 'D']),
            'estado' => 'confirmada',
        ];
    }
}
