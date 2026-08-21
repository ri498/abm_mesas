<?php

namespace Tests\Feature;

use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * GET /api/disponibilidad: lo que el panel usa para pintar el calendario y
 * los horarios antes de reservar.
 *
 * Lo que importa que quede fijado acá es que este endpoint diga exactamente
 * lo mismo que después va a decidir POST /api/reservas. Si se desincronizan,
 * el panel ofrece horarios que la API rechaza (o esconde horarios que sí
 * andaban), que es justo el problema que este endpoint vino a resolver.
 */
class DisponibilidadTest extends TestCase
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

    /**
     * Horas de un día que figuran como disponibles.
     *
     * @return array<int, string>
     */
    private function horasDisponibles(array $dia): array
    {
        return array_values(array_map(
            fn (array $h) => $h['hora'],
            array_filter($dia['horarios'], fn (array $h) => $h['disponible']),
        ));
    }

    public function test_requiere_estar_autenticado(): void
    {
        $respuesta = $this->getJson('/api/disponibilidad?fecha=2026-08-19&cantidad_personas=2');

        $respuesta->assertUnauthorized();
    }

    public function test_ofrece_los_mismos_horarios_que_la_ventana_del_dia(): void
    {
        Carbon::setTestNow('2026-08-17 08:00:00'); // lunes, lejos de todo
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        // Sábado: 22:00 a 02:00, así que en la fecha del sábado los inicios
        // van de 22:00 a 23:30 (misma matriz que HorarioServiceTest).
        $respuesta = $this->getJson('/api/disponibilidad?fecha=2026-08-22&cantidad_personas=2');

        $respuesta->assertOk();
        $respuesta->assertJsonPath('data.2026-08-22.estado', 'disponible');
        $this->assertSame(
            ['22:00', '22:30', '23:00', '23:30'],
            array_column($respuesta->json('data.2026-08-22.horarios'), 'hora'),
        );
    }

    public function test_marca_ocupados_los_horarios_que_se_solapan_con_una_reserva(): void
    {
        Carbon::setTestNow('2026-08-19 08:00:00'); // miércoles
        $user = $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        // La única mesa del salón, tomada de 20:00 a 22:00.
        $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19',
            'hora' => '20:00',
            'cantidad_personas' => 4,
        ])->assertCreated();

        $respuesta = $this->getJson('/api/disponibilidad?fecha=2026-08-19&cantidad_personas=4');

        $respuesta->assertOk();
        $horas = $this->horasDisponibles($respuesta->json('data.2026-08-19'));

        // Una reserva de 2hs bloquea todo inicio en (18:00, 22:00): con la
        // mesa ocupada 20:00-22:00, 18:00 termina justo cuando empieza (no
        // se pisan) y 18:30 ya se solapa.
        $this->assertContains('18:00', $horas);
        $this->assertNotContains('18:30', $horas);
        $this->assertNotContains('21:30', $horas);
        // 22:00 es el último inicio del día y arranca cuando la otra termina.
        $this->assertContains('22:00', $horas);
    }

    public function test_el_dia_queda_lleno_si_ningun_horario_tiene_lugar(): void
    {
        Carbon::setTestNow('2026-08-19 08:00:00');
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        // Más gente de la que entra en el salón: el día abre igual, pero no
        // hay ningún horario que sirva.
        $respuesta = $this->getJson('/api/disponibilidad?fecha=2026-08-19&cantidad_personas=10');

        $respuesta->assertOk();
        $respuesta->assertJsonPath('data.2026-08-19.estado', 'lleno');
        $this->assertSame([], $this->horasDisponibles($respuesta->json('data.2026-08-19')));
    }

    public function test_un_dia_sin_horarios_validos_queda_cerrado(): void
    {
        // Jueves 23:00: el local cierra a medianoche y el último inicio
        // posible (22:00) ya pasó.
        Carbon::setTestNow('2026-08-20 23:00:00');
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $respuesta = $this->getJson('/api/disponibilidad?fecha=2026-08-20&cantidad_personas=2');

        $respuesta->assertOk();
        $respuesta->assertJsonPath('data.2026-08-20.estado', 'cerrado');
        $respuesta->assertJsonPath('data.2026-08-20.horarios', []);
    }

    public function test_ve_las_reservas_que_cruzan_la_medianoche(): void
    {
        Carbon::setTestNow('2026-08-22 08:00:00'); // sábado
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        // Sábado 23:30 a 01:30 del domingo. Queda archivada con fecha del
        // sábado, pero ocupa la mesa dentro del domingo: preguntando solo por
        // `fecha` = domingo no aparecería y el 00:00 del domingo (el único
        // inicio de esa madrugada) se vería libre.
        $this->postJson('/api/reservas', [
            'fecha' => '2026-08-22',
            'hora' => '23:30',
            'cantidad_personas' => 4,
        ])->assertCreated();

        $respuesta = $this->getJson('/api/disponibilidad?fecha=2026-08-23&cantidad_personas=4');

        $respuesta->assertOk();
        $this->assertNotContains('00:00', $this->horasDisponibles($respuesta->json('data.2026-08-23')));
    }

    public function test_al_editar_una_reserva_no_se_bloquea_a_si_misma(): void
    {
        Carbon::setTestNow('2026-08-19 08:00:00');
        $user = $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $reserva = $this->postJson('/api/reservas', [
            'fecha' => '2026-08-19',
            'hora' => '20:00',
            'cantidad_personas' => 4,
        ])->json('data.id');

        // Sin excluirla, su propio horario figura ocupado y el modal de
        // edición no dejaría volver a elegirlo.
        $sinExcluir = $this->getJson('/api/disponibilidad?fecha=2026-08-19&cantidad_personas=4');
        $this->assertNotContains('20:00', $this->horasDisponibles($sinExcluir->json('data.2026-08-19')));

        $excluyendo = $this->getJson(
            "/api/disponibilidad?fecha=2026-08-19&cantidad_personas=4&excepto_reserva={$reserva}");
        $this->assertContains('20:00', $this->horasDisponibles($excluyendo->json('data.2026-08-19')));
    }

    public function test_no_se_puede_espiar_el_salon_ignorando_una_reserva_ajena(): void
    {
        Carbon::setTestNow('2026-08-19 08:00:00');
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $ajena = Reserva::factory()->create([
            'user_id' => User::factory()->create()->id,
            'fecha' => '2026-08-19',
            'inicio' => '2026-08-19 20:00:00',
            'fin' => '2026-08-19 22:00:00',
        ]);

        $this->autenticar(); // otro usuario, no admin

        $respuesta = $this->getJson(
            "/api/disponibilidad?fecha=2026-08-19&cantidad_personas=4&excepto_reserva={$ajena->id}");

        $respuesta->assertForbidden();
    }

    public function test_devuelve_un_estado_por_cada_dia_del_rango(): void
    {
        Carbon::setTestNow('2026-08-19 08:00:00');
        $this->autenticar();
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 4]);

        $respuesta = $this->getJson(
            '/api/disponibilidad?desde=2026-08-19&hasta=2026-08-23&cantidad_personas=2');

        $respuesta->assertOk();
        $this->assertSame(
            ['2026-08-19', '2026-08-20', '2026-08-21', '2026-08-22', '2026-08-23'],
            array_keys($respuesta->json('data')),
        );
    }

    public function test_rechaza_un_rango_dado_vuelta(): void
    {
        $this->autenticar();

        $respuesta = $this->getJson(
            '/api/disponibilidad?desde=2026-08-23&hasta=2026-08-19&cantidad_personas=2');

        $respuesta->assertStatus(422);
    }

    public function test_rechaza_un_rango_desmedido(): void
    {
        $this->autenticar();

        // Pedir años de calendario de una sola vez sería recorrer decenas de
        // miles de slots por request.
        $respuesta = $this->getJson(
            '/api/disponibilidad?desde=2026-01-01&hasta=2027-01-01&cantidad_personas=2');

        $respuesta->assertStatus(422);
    }
}
