<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_usuario_se_puede_registrar_y_queda_logueado(): void
    {
        $respuesta = $this->postJson('/api/register', [
            'name' => 'Juan Pérez',
            'email' => 'juan@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $respuesta->assertCreated();
        $respuesta->assertJsonStructure(['data' => ['id', 'name', 'email'], 'token']);
        $this->assertDatabaseHas('users', ['email' => 'juan@example.com']);
    }

    public function test_no_se_puede_registrar_dos_veces_el_mismo_email(): void
    {
        User::factory()->create(['email' => 'juan@example.com']);

        $respuesta = $this->postJson('/api/register', [
            'name' => 'Juan Pérez',
            'email' => 'juan@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $respuesta->assertStatus(422);
    }

    public function test_un_usuario_registrado_puede_loguearse(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Juan Pérez',
            'email' => 'juan@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated();

        $respuesta = $this->postJson('/api/login', [
            'email' => 'juan@example.com',
            'password' => 'password123',
        ]);

        $respuesta->assertOk();
        $respuesta->assertJsonStructure(['token']);
    }

    public function test_login_con_password_incorrecta_falla(): void
    {
        User::factory()->create(['email' => 'juan@example.com']);

        $respuesta = $this->postJson('/api/login', [
            'email' => 'juan@example.com',
            'password' => 'incorrecta',
        ]);

        $respuesta->assertStatus(422);
    }
}
