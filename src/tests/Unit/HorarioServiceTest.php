<?php

namespace Tests\Unit;

use App\Exceptions\ReservaInvalidaException;
use App\Services\HorarioService;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Fija los *bordes* exactos de cada ventana horaria.
 *
 * Los tests de ReservaTest ya cubren el caso grueso (una hora claramente
 * fuera de horario se rechaza), pero no el último inicio válido de cada día,
 * que es donde pega la asunción de que el fin (inicio + 2hs) tampoco puede
 * pasar el cierre.
 *
 * Importa además porque `panel.blade.php` **duplica esta lógica en JS**
 * (`ventanaPara` / `esInicioValido`) para ofrecer solo las horas válidas en
 * el <select> de reservar. Si se cambian las reglas acá y no allá, el panel
 * queda ofreciendo horarios que la API rechaza. Esta matriz es el contrato
 * que las dos implementaciones tienen que cumplir.
 */
class HorarioServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function bordesDeLasVentanas(): array
    {
        return [
            // Miércoles: 10:00 a 24:00. Con 2hs de duración el último inicio
            // posible es 22:00 (termina justo a la medianoche).
            'L-V justo antes de abrir'      => ['2026-08-19 09:30', false],
            'L-V en la apertura'            => ['2026-08-19 10:00', true],
            'L-V último inicio posible'     => ['2026-08-19 22:00', true],
            'L-V se pasaría del cierre'     => ['2026-08-19 22:30', false],

            // Sábado: 22:00 a 02:00 del domingo.
            'Sáb madrugada (aún cerrado)'   => ['2026-08-22 00:00', false],
            'Sáb justo antes de abrir'      => ['2026-08-22 21:30', false],
            'Sáb en la apertura'            => ['2026-08-22 22:00', true],
            'Sáb último inicio del día'     => ['2026-08-22 23:30', true],

            // Domingo: la madrugada es la cola de la ventana del sábado
            // (00:00 termina exactamente a las 02:00), y después 12:00 a 16:00.
            'Dom cola del sábado'           => ['2026-08-23 00:00', true],
            'Dom cola, se pasa del cierre'  => ['2026-08-23 00:30', false],
            'Dom entre medio (cerrado)'     => ['2026-08-23 11:30', false],
            'Dom en la apertura'            => ['2026-08-23 12:00', true],
            'Dom último inicio posible'     => ['2026-08-23 14:00', true],
            'Dom se pasaría del cierre'     => ['2026-08-23 14:30', false],
        ];
    }

    #[DataProvider('bordesDeLasVentanas')]
    public function test_valida_los_bordes_de_cada_ventana(string $inicio, bool $esValido): void
    {
        // "Ahora" bien lejos de todos los casos para que la antelación mínima
        // nunca sea la razón del rechazo: acá solo se mide la ventana horaria.
        $ahora = Carbon::parse('2026-08-17 08:00:00');

        $servicio = new HorarioService();
        $inicioCarbon = Carbon::parse($inicio);
        $fin = $inicioCarbon->copy()->addMinutes(HorarioService::DURACION_DEFAULT_MINUTOS);

        $excepcion = null;

        try {
            $servicio->validar($inicioCarbon, $fin, $ahora);
        } catch (ReservaInvalidaException $e) {
            $excepcion = $e;
        }

        if ($esValido) {
            $this->assertNull(
                $excepcion,
                "Se esperaba que {$inicio} fuera válido, pero se rechazó: " . ($excepcion?->getMessage() ?? '')
            );
        } else {
            $this->assertNotNull($excepcion, "Se esperaba que {$inicio} fuera rechazado, pero se aceptó.");
        }
    }

    /**
     * Las ventanas *completas* de cada tipo de día, en pasos de 30'.
     *
     * Es la misma matriz que `VENTANAS_ESPERADAS` en
     * `tests/js/horarios.test.mjs`: ahora hay tres implementaciones de estas
     * reglas (validar() acá, slotsDe() acá al lado, y slotsPara() en el JS del
     * panel) y las tres tienen que dar exactamente esta lista.
     *
     * @return array<string, array{0: string, 1: array<int, string>}>
     */
    public static function ventanasCompletas(): array
    {
        return [
            // Miércoles: 10:00 a 24:00, último inicio 22:00 (termina justo a
            // medianoche).
            'L-V' => ['2026-08-19', [
                '10:00', '10:30', '11:00', '11:30', '12:00', '12:30', '13:00', '13:30',
                '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00', '17:30',
                '18:00', '18:30', '19:00', '19:30', '20:00', '20:30', '21:00', '21:30', '22:00',
            ]],

            // Sábado: 22:00 a 02:00 del domingo. En la fecha del sábado sólo
            // se ve hasta 23:30; el resto cae en la fecha del domingo.
            'Sábado' => ['2026-08-22', ['22:00', '22:30', '23:00', '23:30']],

            // Domingo: la cola del sábado (00:00, que termina justo 02:00) y
            // después su propia ventana de 12 a 16.
            'Domingo' => ['2026-08-23', ['00:00', '12:00', '12:30', '13:00', '13:30', '14:00']],
        ];
    }

    #[DataProvider('ventanasCompletas')]
    public function test_enumera_los_inicios_validos_de_cada_dia(string $fecha, array $esperados): void
    {
        $ahora = Carbon::parse('2026-08-17 08:00:00'); // lejos, la antelación no filtra nada

        $this->assertSame($esperados, (new HorarioService())->slotsDe($fecha, $ahora));
    }

    public function test_no_enumera_horarios_de_un_dia_ya_cerrado(): void
    {
        // Jueves 23:00: ya pasó el último inicio posible del día (22:00).
        $ahora = Carbon::parse('2026-08-20 23:00:00');

        $this->assertSame([], (new HorarioService())->slotsDe('2026-08-20', $ahora));
    }

    public function test_la_antelacion_minima_tambien_recorta_los_inicios_enumerados(): void
    {
        $servicio = new HorarioService();

        // Jueves 19:45: las 20:00 quedan a 15' justos, el borde entra.
        $this->assertContains('20:00', $servicio->slotsDe('2026-08-20', Carbon::parse('2026-08-20 19:45:00')));
        // Un minuto después ya faltan 14'.
        $this->assertNotContains('20:00', $servicio->slotsDe('2026-08-20', Carbon::parse('2026-08-20 19:46:00')));
    }

    public function test_la_antelacion_minima_se_mide_contra_ahora(): void
    {
        $servicio = new HorarioService();
        $inicio = Carbon::parse('2026-08-19 20:00:00'); // miércoles, en horario
        $fin = $inicio->copy()->addMinutes(HorarioService::DURACION_DEFAULT_MINUTOS);

        // Exactamente 15' antes: el borde es inclusivo, tiene que pasar.
        $servicio->validar($inicio, $fin, Carbon::parse('2026-08-19 19:45:00'));

        $this->expectException(ReservaInvalidaException::class);
        $servicio->validar($inicio, $fin, Carbon::parse('2026-08-19 19:46:00'));
    }
}
