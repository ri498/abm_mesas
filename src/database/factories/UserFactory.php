<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => 'user',
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Usuario con permisos de administrador (ABM de mesas, listado global
     * de reservas). No estaba en la consigna original.
     *
     * Usa afterCreating() en vez de state() a propósito: 'role' no está en
     * User::$fillable (ver el modelo), así que si se pasara por el array de
     * atributos del factory (que se crea vía fill(), sujeto al mismo guard
     * de mass-assignment que un request normal) quedaría silenciosamente
     * ignorado y el usuario terminaría siendo 'user'. afterCreating() setea
     * la propiedad directamente sobre el modelo ya instanciado, que no pasa
     * por fill() y por lo tanto no lo bloquea.
     */
    public function admin(): static
    {
        return $this->afterCreating(function (User $user) {
            $user->role = 'admin';
            $user->save();
        });
    }
}
