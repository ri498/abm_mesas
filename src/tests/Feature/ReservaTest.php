<?php

namespace Tests\Feature;

use App\Models\Mesa;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Nota: cada test fija su propio Carbon::setTestNow() con el momento exacto
 * que necesita, para no depender de la fecha/hora real de ejecución y para
 * poder aislar cada regla de negocio (horario vs. antelación) sin que una
 * interfiera con la otra.
 */
class ReservaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function autenticar(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        return $user;
    }

    private function autenticarAdmin(): User
    {
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user, ['*']);

        return $user;
    }

    public function test_crea_una_reserva_dentro_del_horario_permitido(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00'); // miércoles
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $respuesta = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19',
            'hora' => '20:00', // dentro de L-V 10-24, con más de 15' de anticipación
            'cantidad_personas' => 4,
        ]);

        $respuesta->assertCreated();
        $respuesta->assertJsonPath('data.ubicacion', 'A');
        $respuesta->assertJsonCount(1, 'data.mesas');
        $this->assertDatabaseHas('reservas', ['ubicacion' => 'A', 'cantidad_personas' => 4]);
    }

    public function test_rechaza_reserva_fuera_del_horario_de_atencion(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00'); // miércoles 09:00
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        // 09:30 tiene de sobra los 15' de anticipación, pero el local abre
        // recién a las 10:00: la única regla que debería fallar es el horario.
        $respuesta = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19',
            'hora' => '09:30',
            'cantidad_personas' => 2,
        ]);

        $respuesta->assertStatus(422);
        $this->assertDatabaseCount('reservas', 0);
    }

    public function test_rechaza_reserva_con_menos_de_15_minutos_de_anticipacion(): void
    {
        Carbon::setTestNow('2026-08-19 19:50:00'); // miércoles, bien dentro de horario
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        // Faltan 10 minutos para las 20:00: horario válido, antelación no.
        $respuesta = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19',
            'hora' => '20:00',
            'cantidad_personas' => 2,
        ]);

        $respuesta->assertStatus(422);
        $this->assertDatabaseCount('reservas', 0);
    }

    public function test_acepta_el_domingo_solo_entre_12_y_16(): void
    {
        Carbon::setTestNow('2026-08-20 08:00:00'); // jueves, con margen de sobra
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        // 2026-08-23 es domingo
        $respuesta = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-23',
            'hora' => '17:00', // fuera de la ventana 12-16
            'cantidad_personas' => 2,
        ]);

        $respuesta->assertStatus(422);
    }

    public function test_asigna_ubicacion_por_orden_y_une_hasta_3_mesas(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');
        $this->autenticar();

        // Ubicación A: como máximo entran 5 personas uniendo sus 2 mesas.
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 2]);
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 2, 'capacidad' => 3]);

        // Ubicación B: combinando 2 mesas (4+6) llega justo a 10, sin
        // desperdicio; también podría usar 3 mesas pero el servicio debe
        // preferir la de menos mesas.
        Mesa::factory()->create(['ubicacion' => 'B', 'numero' => 1, 'capacidad' => 4]);
        Mesa::factory()->create(['ubicacion' => 'B', 'numero' => 2, 'capacidad' => 6]);
        Mesa::factory()->create(['ubicacion' => 'B', 'numero' => 3, 'capacidad' => 4]);

        $respuesta = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19',
            'hora' => '20:00',
            'cantidad_personas' => 10,
        ]);

        $respuesta->assertCreated();
        $respuesta->assertJsonPath('data.ubicacion', 'B');
        $respuesta->assertJsonCount(2, 'data.mesas'); // no 3: prefiere la combinación más chica
    }

    public function test_rechaza_reserva_que_supera_lo_que_permiten_3_mesas(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 2, 'capacidad' => 4]);

        $respuesta = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19',
            'hora' => '20:00',
            'cantidad_personas' => 999,
        ]);

        $respuesta->assertStatus(422);
    }

    public function test_requiere_autenticacion(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');

        $respuesta = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19',
            'hora' => '20:00',
            'cantidad_personas' => 2,
        ]);

        $respuesta->assertStatus(401);
    }

    public function test_dos_usuarios_registrados_no_pueden_reservar_la_misma_mesa_en_el_mismo_horario(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');

        // Una sola mesa en todo el sistema: si el segundo usuario lograra
        // reservar, sería porque se le asignó una mesa ya ocupada por el
        // primero (el bug que esta prueba busca detectar).
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $token1 = $this->postJson('/api/register', [
            'name' => 'Usuario Uno', 'email' => 'uno@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->json('token');

        $token2 = $this->postJson('/api/register', [
            'name' => 'Usuario Dos', 'email' => 'dos@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->json('token');

        $payload = ['fecha' => '2026-08-19', 'hora' => '20:00', 'cantidad_personas' => 4];

        $this->withToken($token1)->postJson('/api/reservas', $payload)->assertCreated();

        // Mismo horario, misma (única) mesa posible: debe rechazarse.
        $this->withToken($token2)->postJson('/api/reservas', $payload)->assertStatus(422);

        $this->assertDatabaseCount('reservas', 1);
    }

    public function test_dos_usuarios_registrados_reciben_ubicaciones_distintas_si_la_primera_ya_se_ocupo(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');

        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);
        Mesa::factory()->create(['ubicacion' => 'B', 'numero' => 1, 'capacidad' => 4]);

        $token1 = $this->postJson('/api/register', [
            'name' => 'Usuario Uno', 'email' => 'uno@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->json('token');

        $token2 = $this->postJson('/api/register', [
            'name' => 'Usuario Dos', 'email' => 'dos@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->json('token');

        $payload = ['fecha' => '2026-08-19', 'hora' => '20:00', 'cantidad_personas' => 4];

        $this->withToken($token1)->postJson('/api/reservas', $payload)
            ->assertCreated()
            ->assertJsonPath('data.ubicacion', 'A');

        // A ya no tiene mesas libres a esa hora: pasa automáticamente a B.
        $this->withToken($token2)->postJson('/api/reservas', $payload)
            ->assertCreated()
            ->assertJsonPath('data.ubicacion', 'B');

        $this->assertDatabaseCount('reservas', 2);
    }

    public function test_listado_por_fecha_agrupa_por_ubicacion_con_sus_mesas(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');
        // GET /api/reservas (listado global, punto 4) es admin-only: ver
        // test_un_usuario_normal_no_puede_ver_el_listado_global más abajo.
        $admin = $this->autenticarAdmin();

        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);
        Mesa::factory()->create(['ubicacion' => 'C', 'numero' => 1, 'capacidad' => 4]);

        $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19', 'hora' => '20:00', 'cantidad_personas' => 4,
        ])->assertCreated();

        // Fuerza la segunda reserva a caer en C: ocupamos A primero a la
        // misma hora para que la única mesa de A ya no esté libre.
        $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19', 'hora' => '20:00', 'cantidad_personas' => 4,
        ])->assertCreated();

        $respuesta = $this->getJson('/api/reservas?fecha=2026-08-19');

        $respuesta->assertOk();
        $respuesta->assertJsonPath('data.A.0.mesas', [1]);
        $respuesta->assertJsonPath('data.C.0.mesas', [1]);
        $respuesta->assertJsonPath('data.A.0.usuario.id', $admin->id);
        $respuesta->assertJsonPath('data.A.0.usuario.email', $admin->email);
    }

    public function test_listado_por_rango_incluye_los_dos_extremos_y_excluye_lo_de_afuera(): void
    {
        Carbon::setTestNow('2026-08-17 09:00:00'); // lunes
        $this->autenticarAdmin();

        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        // Tres días distintos; el rango pedido abarca solo los dos primeros.
        foreach (['2026-08-17', '2026-08-18', '2026-08-19'] as $fecha) {
            $this->postJson('/api/reservas', [
                'fecha' => $fecha, 'hora' => '20:00', 'cantidad_personas' => 4,
            ])->assertCreated();
        }

        $respuesta = $this->getJson('/api/reservas?desde=2026-08-17&hasta=2026-08-18');

        $respuesta->assertOk();
        $respuesta->assertJsonPath('desde', '2026-08-17');
        $respuesta->assertJsonPath('hasta', '2026-08-18');
        $respuesta->assertJsonCount(2, 'data.A');
        $respuesta->assertJsonPath('data.A.0.fecha', '2026-08-17');
        $respuesta->assertJsonPath('data.A.1.fecha', '2026-08-18');
    }

    public function test_el_listado_rechaza_un_rango_invertido(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');
        $this->autenticarAdmin();

        $this->getJson('/api/reservas?desde=2026-08-19&hasta=2026-08-18')
            ->assertStatus(422)
            ->assertJsonValidationErrors('hasta');
    }

    public function test_el_listado_exige_un_rango_o_una_fecha(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');
        $this->autenticarAdmin();

        $this->getJson('/api/reservas')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['desde', 'hasta']);
    }

    public function test_un_usuario_normal_no_puede_ver_el_listado_global(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');
        $this->autenticar();

        $this->getJson('/api/reservas?fecha=2026-08-19')->assertStatus(403);
    }

    public function test_un_usuario_puede_cancelar_su_propia_reserva(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $reservaId = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19', 'hora' => '20:00', 'cantidad_personas' => 4,
        ])->json('data.id');

        $this->deleteJson("/api/reservas/{$reservaId}")->assertOk();
        $this->assertDatabaseHas('reservas', ['id' => $reservaId, 'estado' => 'cancelada']);

        // Cancelar una reserva ya cancelada no debería ser un 200 silencioso.
        $this->deleteJson("/api/reservas/{$reservaId}")->assertStatus(422);
    }

    public function test_un_usuario_no_puede_cancelar_la_reserva_de_otro_usuario(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');
        $duenio = $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $reservaId = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19', 'hora' => '20:00', 'cantidad_personas' => 4,
        ])->json('data.id');

        // Otro usuario, distinto del dueño, intenta cancelarla.
        Sanctum::actingAs(User::factory()->create(), ['*']);
        $this->deleteJson("/api/reservas/{$reservaId}")->assertStatus(403);

        $this->assertDatabaseHas('reservas', ['id' => $reservaId, 'estado' => 'confirmada']);
    }

    public function test_un_admin_puede_cancelar_la_reserva_de_cualquier_usuario(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $reservaId = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19', 'hora' => '20:00', 'cantidad_personas' => 4,
        ])->json('data.id');

        $this->autenticarAdmin();
        $this->deleteJson("/api/reservas/{$reservaId}")->assertOk();
        $this->assertDatabaseHas('reservas', ['id' => $reservaId, 'estado' => 'cancelada']);
    }

    public function test_un_usuario_puede_editar_su_propia_reserva_y_libera_la_mesa_anterior(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $reservaId = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19', 'hora' => '20:00', 'cantidad_personas' => 4,
        ])->json('data.id');

        // Mismo día, otro horario: como es la única mesa del sistema, si la
        // edición no liberara la mesa vieja correctamente esto fallaría por
        // "conflicto consigo misma".
        $respuesta = $this->putJson("/api/reservas/{$reservaId}", [
            'fecha' => '2026-08-19', 'hora' => '21:00', 'cantidad_personas' => 4,
        ]);

        $respuesta->assertOk();
        $respuesta->assertJsonPath('data.inicio', '2026-08-19 21:00');
        // Se edita la misma fila: mismo id, sigue confirmada y no queda un
        // duplicado cancelado colgando.
        $respuesta->assertJsonPath('data.id', $reservaId);
        $this->assertDatabaseHas('reservas', [
            'id' => $reservaId, 'estado' => 'confirmada', 'inicio' => '2026-08-19 21:00:00',
        ]);
        $this->assertDatabaseCount('reservas', 1);
    }

    public function test_editar_una_reserva_sin_cambiar_nada_la_deja_igual(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $original = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19', 'hora' => '20:00', 'cantidad_personas' => 4,
        ])->json('data');

        // Mismos datos que ya tenía: no la cancela ni la duplica.
        $respuesta = $this->putJson("/api/reservas/{$original['id']}", [
            'fecha' => '2026-08-19', 'hora' => '20:00', 'cantidad_personas' => 4,
        ]);

        $respuesta->assertOk();
        $respuesta->assertJsonPath('data', $original);
        $this->assertDatabaseCount('reservas', 1);
        $this->assertDatabaseHas('reservas', ['id' => $original['id'], 'estado' => 'confirmada']);
    }

    public function test_guardar_sin_cambios_no_falla_aunque_ya_pase_la_antelacion_minima(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $reservaId = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19', 'hora' => '20:00', 'cantidad_personas' => 4,
        ])->json('data.id');

        // Ya pasó la ventana de 15': reservar esto de cero ahora daría 422,
        // pero guardar sin tocar nada no es un cambio que haya que revalidar.
        Carbon::setTestNow('2026-08-19 19:55:00');

        $this->putJson("/api/reservas/{$reservaId}", [
            'fecha' => '2026-08-19', 'hora' => '20:00', 'cantidad_personas' => 4,
        ])->assertOk();

        $this->assertDatabaseHas('reservas', ['id' => $reservaId, 'estado' => 'confirmada']);
    }

    public function test_editar_una_reserva_a_un_horario_invalido_no_toca_la_original(): void
    {
        Carbon::setTestNow('2026-08-19 09:00:00');
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $reservaId = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19', 'hora' => '20:00', 'cantidad_personas' => 4,
        ])->json('data.id');

        // 09:30 está fuera del horario de atención (abre a las 10hs).
        $respuesta = $this->putJson("/api/reservas/{$reservaId}", [
            'fecha' => '2026-08-19', 'hora' => '09:30', 'cantidad_personas' => 4,
        ]);

        $respuesta->assertStatus(422);
        // La transacción se revirtió: la reserva original sigue confirmada,
        // sin una segunda fila cancelada colgando.
        $this->assertDatabaseHas('reservas', ['id' => $reservaId, 'estado' => 'confirmada']);
        $this->assertDatabaseCount('reservas', 1);
    }
}
