<?php

namespace App\Services;

use App\Models\Mesa;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Responde "¿queda lugar?" para cada día y cada horario de un rango, dada una
 * cantidad de personas. Es lo que le permite al panel pintar el calendario con
 * el punto verde de disponibilidad y ofrecer solo los horarios que la API
 * realmente puede aceptar, en vez de dejar que el usuario elija a ciegas y se
 * entere recién al apretar "Reservar".
 *
 * Es una vista **consultiva**: mira sin tomar locks y sin escribir nada. La
 * decisión real la sigue tomando ReservaService dentro de una transacción con
 * lockForUpdate (ver DESIGN.md), así que entre este cálculo y el
 * POST puede aparecer una reserva de otro usuario y dejar el slot ocupado. Por
 * eso lo que se pinta acá nunca reemplaza la validación del backend.
 *
 * ### Por qué NO usa DisponibilidadCacheService
 *
 * Ese caché está keyeado por ubicación+fecha, y acá hacen falta dos cosas que
 * esa forma no da:
 *
 *  1. Un rango completo (un mes de calendario) serían 4 ubicaciones x 30 días
 *     = 120 claves y, en frío, 120 consultas.
 *  2. Los intervalos que cruzan la medianoche. Una reserva del sábado 23:00
 *     está archivada con `fecha` = sábado pero ocupa las mesas hasta la 01:00
 *     del domingo; preguntando solo por las claves del domingo no aparece.
 *     ReservaService puede convivir con eso porque su decisión final revalida
 *     contra la base (`hayConflictoReal`), pero un calendario que dibuja
 *     "libre" donde no lo hay no tiene esa red.
 *
 * Con una sola consulta por rango —filtrando por solapamiento de
 * `inicio`/`fin`, no por `fecha`— se resuelven las dos, en el mismo espíritu
 * que el listado del punto 4.
 */
class DisponibilidadService
{
    /** Ningún horario válido ese día: cerrado, o ya pasó el último inicio. */
    public const ESTADO_CERRADO = 'cerrado';

    /** Hay horarios, pero ninguno con mesas para esa cantidad de personas. */
    public const ESTADO_LLENO = 'lleno';

    public const ESTADO_DISPONIBLE = 'disponible';

    public function __construct(
        private readonly HorarioService $horarioService,
    ) {
    }

    /**
     * @param  int|null  $exceptoReservaId  Reserva a ignorar como ocupante. Al
     *   editar, la reserva que se está editando bloquea sus propias mesas y el
     *   horario en el que ya está se vería "lleno" (ver ReservaService::actualizar,
     *   que por lo mismo la cancela dentro de la transacción).
     * @return array<string, array{estado: string, horarios: array<int, array{hora: string, disponible: bool}>}>
     */
    public function porRango(string $desde, string $hasta, int $cantidadPersonas, ?int $exceptoReservaId = null): array
    {
        $mesasPorUbicacion = Mesa::query()->get()->groupBy('ubicacion');
        $ocupacion = $this->ocupacionPorMesa($desde, $hasta, $exceptoReservaId);

        $resultado = [];

        foreach ($this->fechasDelRango($desde, $hasta) as $fecha) {
            $horarios = [];

            foreach ($this->horarioService->slotsDe($fecha) as $hora) {
                $inicio = Carbon::parse("{$fecha} {$hora}");

                $horarios[] = [
                    'hora' => $hora,
                    'disponible' => $this->hayLugar(
                        $mesasPorUbicacion,
                        $ocupacion,
                        $inicio->getTimestamp(),
                        $inicio->copy()->addMinutes(HorarioService::DURACION_DEFAULT_MINUTOS)->getTimestamp(),
                        $cantidadPersonas,
                    ),
                ];
            }

            $resultado[$fecha] = [
                'estado' => $this->estadoDelDia($horarios),
                'horarios' => $horarios,
            ];
        }

        return $resultado;
    }

    /**
     * @param  array<int, array{hora: string, disponible: bool}>  $horarios
     */
    private function estadoDelDia(array $horarios): string
    {
        if ($horarios === []) {
            return self::ESTADO_CERRADO;
        }

        foreach ($horarios as $horario) {
            if ($horario['disponible']) {
                return self::ESTADO_DISPONIBLE;
            }
        }

        return self::ESTADO_LLENO;
    }

    /**
     * ¿Alguna ubicación puede recibir a esa cantidad de personas en ese rato?
     *
     * No importa *cuál*: para el punto del calendario alcanza con que exista
     * una. Cuál se termina usando lo decide ReservaService con su orden
     * A -> B -> C -> D cuando la reserva se confirma de verdad.
     *
     * @param  Collection<string, Collection<int, Mesa>>  $mesasPorUbicacion
     * @param  array<int, array<int, array{0: int, 1: int}>>  $ocupacion
     */
    private function hayLugar(
        Collection $mesasPorUbicacion,
        array $ocupacion,
        int $inicio,
        int $fin,
        int $cantidadPersonas,
    ): bool {
        foreach ($mesasPorUbicacion as $mesas) {
            $libres = $mesas->reject(
                fn (Mesa $mesa) => $this->estaOcupada($ocupacion[$mesa->id] ?? [], $inicio, $fin)
            );

            if (ReservaService::capacidadCombinable($libres) >= $cantidadPersonas) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $intervalos
     */
    private function estaOcupada(array $intervalos, int $inicio, int $fin): bool
    {
        foreach ($intervalos as [$ocupadoDesde, $ocupadoHasta]) {
            // Solapamiento estricto: una reserva que termina justo cuando
            // empieza la otra no molesta (mismo criterio que hayConflictoReal).
            if ($ocupadoDesde < $fin && $ocupadoHasta > $inicio) {
                return true;
            }
        }

        return false;
    }

    /**
     * Intervalos ocupados por mesa, como timestamps, en una sola consulta.
     *
     * El filtro va contra `inicio`/`fin` (datetime) y no contra `fecha`: además
     * de atrapar las reservas que cruzan la medianoche, evita el `DATE()` que
     * se comporta distinto en MySQL y sqlite (ver la nota del punto 4 en
     * DESIGN.md).
     *
     * @return array<int, array<int, array{0: int, 1: int}>> mesa_id => intervalos
     */
    private function ocupacionPorMesa(string $desde, string $hasta, ?int $exceptoReservaId): array
    {
        $inicioRango = Carbon::parse($desde)->startOfDay();
        // El último slot del último día puede terminar de madrugada del día
        // siguiente (sábado 23:30 + 2hs = 01:30 del domingo).
        $finRango = Carbon::parse($hasta)->addDay()->setTime(2, 0);

        $filas = DB::table('reserva_mesa')
            ->join('reservas', 'reservas.id', '=', 'reserva_mesa.reserva_id')
            ->where('reservas.estado', 'confirmada')
            ->where('reservas.inicio', '<', $finRango)
            ->where('reservas.fin', '>', $inicioRango)
            ->when($exceptoReservaId !== null, fn ($query) => $query->where('reservas.id', '!=', $exceptoReservaId))
            ->select(['reserva_mesa.mesa_id', 'reservas.inicio', 'reservas.fin'])
            ->get();

        $ocupacion = [];

        foreach ($filas as $fila) {
            // Se parsea una vez por reserva y después se compara por timestamp:
            // el mismo intervalo se consulta en decenas de slots.
            $ocupacion[(int) $fila->mesa_id][] = [
                Carbon::parse($fila->inicio)->getTimestamp(),
                Carbon::parse($fila->fin)->getTimestamp(),
            ];
        }

        return $ocupacion;
    }

    /**
     * @return array<int, string>
     */
    private function fechasDelRango(string $desde, string $hasta): array
    {
        $fechas = [];
        $fin = Carbon::parse($hasta)->startOfDay();

        for ($dia = Carbon::parse($desde)->startOfDay(); $dia->lte($fin); $dia->addDay()) {
            $fechas[] = $dia->format('Y-m-d');
        }

        return $fechas;
    }
}
