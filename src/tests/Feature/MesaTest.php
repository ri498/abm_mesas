<?php

namespace Tests\Feature;

use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MesaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // El ABM de mesas es admin-only (no estaba en la consigna, ver
        // DESIGN.md): estos tests ejercitan el camino feliz autenticados
        // como admin. La restricción en sí se prueba más abajo.
        Sanctum::actingAs(User::factory()->admin()->create(), ['*']);
    }

    public function test_lista_mesas(): void
    {
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $this->getJson('/api/mesas')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_crea_una_mesa(): void
    {
        $respuesta = $this->postJson('/api/mesas', [
            'ubicacion' => 'A',
            'numero' => 1,
            'capacidad' => 4,
        ]);

        $respuesta->assertCreated();
        $this->assertDatabaseHas('mesas', ['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);
    }

    public function test_no_permite_numero_de_mesa_duplicado_en_la_misma_ubicacion(): void
    {
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $respuesta = $this->postJson('/api/mesas', [
            'ubicacion' => 'A',
            'numero' => 1,
            'capacidad' => 2,
        ]);

        $respuesta->assertStatus(422);
    }

    public function test_permite_el_mismo_numero_en_ubicaciones_distintas(): void
    {
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $respuesta = $this->postJson('/api/mesas', [
            'ubicacion' => 'B',
            'numero' => 1,
            'capacidad' => 2,
        ]);

        $respuesta->assertCreated();
    }

    public function test_actualiza_una_mesa(): void
    {
        $mesa = Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $respuesta = $this->putJson("/api/mesas/{$mesa->id}", ['capacidad' => 6]);

        $respuesta->assertOk();
        $this->assertDatabaseHas('mesas', ['id' => $mesa->id, 'capacidad' => 6]);
    }

    public function test_elimina_una_mesa_sin_reservas(): void
    {
        $mesa = Mesa::factory()->create();

        $this->deleteJson("/api/mesas/{$mesa->id}")->assertNoContent();
        $this->assertDatabaseMissing('mesas', ['id' => $mesa->id]);
    }

    public function test_no_elimina_una_mesa_con_reservas_confirmadas(): void
    {
        $mesa = Mesa::factory()->create();
        $reserva = Reserva::factory()->create(['estado' => 'confirmada']);
        $reserva->mesas()->attach($mesa->id);

        $respuesta = $this->deleteJson("/api/mesas/{$mesa->id}");

        $respuesta->assertStatus(422);
        $this->assertDatabaseHas('mesas', ['id' => $mesa->id]);
    }

    public function test_un_usuario_normal_no_puede_administrar_mesas(): void
    {
        // Pisa el actingAs admin del setUp con un usuario común: un cliente
        // registrado no debería poder dar de alta/baja mesas del salón.
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $this->getJson('/api/mesas')->assertStatus(403);
        $this->postJson('/api/mesas', ['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4])
            ->assertStatus(403);
    }
}
