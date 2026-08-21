<?php

namespace App\Services;

use App\Exceptions\ReservaInvalidaException;
use App\Models\Mesa;
use App\Models\Reserva;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Orquesta la creación de una reserva: valida horario, elige ubicación
 * "por orden" (A -> B -> C -> D) y arma la combinación de hasta 3 mesas
 * dentro de esa única ubicación que mejor cubra la cantidad de personas.
 *
 * El caché de disponibilidad (Redis) se usa como pre-filtro rápido para no
 * pegarle a la base por cada ubicación/combinación candidata; la decisión
 * final siempre se revalida contra la base de datos dentro de una
 * transacción con locking, para que dos reservas concurrentes no puedan
 * pisarse la misma mesa.
 */
class ReservaService
{
    private const UBICACIONES_EN_ORDEN = ['A', 'B', 'C', 'D'];
    public const MAXIMO_MESAS_POR_RESERVA = 3;
    private const REINTENTOS_POR_CONFLICTO = 2;

    public function __construct(
        private readonly HorarioService $horarioService,
        private readonly DisponibilidadCacheService $disponibilidad,
    ) {
    }

    /**
     * @throws ReservaInvalidaException
     */
    public function reservar(User $user, string $fecha, string $horaInicio, int $cantidadPersonas): Reserva
    {
        return $this->asignar($user, $fecha, $horaInicio, $cantidadPersonas, null);
    }

    /**
     * Modifica una reserva existente (no estaba en la consigna original).
     *
     * Edita **la misma fila**: la reserva conserva su id. Para poder buscar
     * mesas sin chocar consigo misma, primero se marca como 'cancelada'
     * dentro de la transacción (así deja de contar como ocupante en
     * hayConflictoReal() y en el caché) y después la asignación reescribe esa
     * misma fila con los datos nuevos y hace sync() de las mesas. Si algo
     * falla (horario inválido, sin disponibilidad), la excepción revierte la
     * transacción y la reserva queda exactamente como estaba.
     *
     * Antes esto era "cancelar + crear una nueva", lo que dejaba una fila
     * cancelada colgando y cambiaba el id en cada edición — al guardar sin
     * tocar nada se veía la reserva original cancelada y un duplicado nuevo.
     *
     * @throws ReservaInvalidaException
     */
    public function actualizar(Reserva $reserva, string $fecha, string $horaInicio, int $cantidadPersonas): Reserva
    {
        // Guardar sin cambiar nada no tiene que hacer *nada*: ni reasignar
        // mesas, ni revalidar el horario (una reserva vieja para dentro de un
        // rato fallaría por la antelación de 15' sin que el usuario haya
        // pedido ningún cambio).
        if (! $this->hayCambios($reserva, $fecha, $horaInicio, $cantidadPersonas)) {
            return $reserva->load('mesas');
        }

        $ubicacionAnterior = $reserva->ubicacion;
        $fechaAnterior = $reserva->fecha->format('Y-m-d');

        try {
            return DB::transaction(function () use ($reserva, $fecha, $horaInicio, $cantidadPersonas, $ubicacionAnterior, $fechaAnterior) {
                $reserva->update(['estado' => 'cancelada']);
                $this->disponibilidad->invalidar($ubicacionAnterior, $fechaAnterior);

                // El dueño no cambia aunque la edición la haga un admin.
                return $this->asignar($reserva->user, $fecha, $horaInicio, $cantidadPersonas, $reserva);
            });
        } finally {
            // También en el camino de error: la búsqueda repobló el caché de
            // la ubicación anterior *dentro* de la transacción, viendo la
            // reserva como cancelada. Si se revirtió, ese caché quedó diciendo
            // que las mesas están libres cuando siguen ocupadas.
            $this->disponibilidad->invalidar($ubicacionAnterior, $fechaAnterior);
        }
    }

    private function hayCambios(Reserva $reserva, string $fecha, string $horaInicio, int $cantidadPersonas): bool
    {
        return $reserva->fecha->format('Y-m-d') !== $fecha
            || $reserva->inicio->format('H:i') !== $horaInicio
            || $reserva->cantidad_personas !== $cantidadPersonas;
    }

    /**
     * Aplica las reglas del punto 3 y escribe el resultado. Con
     * $reservaExistente en null crea una reserva nueva; si no, reescribe esa
     * misma fila (ver actualizar()).
     *
     * @throws ReservaInvalidaException
     */
    private function asignar(
        User $user,
        string $fecha,
        string $horaInicio,
        int $cantidadPersonas,
        ?Reserva $reservaExistente,
    ): Reserva {
        $inicio = Carbon::parse("{$fecha} {$horaInicio}");
        $fin = $inicio->copy()->addMinutes(HorarioService::DURACION_DEFAULT_MINUTOS);

        $this->horarioService->validar($inicio, $fin);

        if ($cantidadPersonas > $this->capacidadMaximaPosiblePorUbicacion()) {
            throw ReservaInvalidaException::capacidadExcedeLimiteDeMesas(self::MAXIMO_MESAS_POR_RESERVA);
        }

        foreach (self::UBICACIONES_EN_ORDEN as $ubicacion) {
            $reserva = $this->intentarReservarEnUbicacion(
                $user, $ubicacion, $fecha, $inicio, $fin, $cantidadPersonas,
                self::REINTENTOS_POR_CONFLICTO, $reservaExistente
            );

            if ($reserva !== null) {
                return $reserva;
            }
        }

        throw ReservaInvalidaException::sinDisponibilidad();
    }

    private function intentarReservarEnUbicacion(
        User $user,
        string $ubicacion,
        string $fecha,
        Carbon $inicio,
        Carbon $fin,
        int $cantidadPersonas,
        int $intentosRestantes,
        ?Reserva $reservaExistente = null,
    ): ?Reserva {
        $mesasDisponibles = $this->mesasDisponiblesSegunCache($ubicacion, $fecha, $inicio, $fin);

        $combinacion = $this->mejorCombinacion($mesasDisponibles, $cantidadPersonas);

        if ($combinacion === null) {
            return null;
        }

        $resultado = DB::transaction(function () use ($user, $ubicacion, $fecha, $inicio, $fin, $cantidadPersonas, $combinacion, $reservaExistente) {
            $idsOrdenados = collect($combinacion)->pluck('id')->sort()->values()->all();

            // Lock pesimista en orden estable de id: serializa transacciones
            // concurrentes que compitan por las mismas mesas y evita deadlocks
            // cruzados entre dos reservas que se solapan parcialmente.
            Mesa::query()->whereIn('id', $idsOrdenados)->orderBy('id')->lockForUpdate()->get();

            if ($this->hayConflictoReal($idsOrdenados, $inicio, $fin)) {
                return null; // Otra transacción ganó la carrera: se reintenta afuera.
            }

            $atributos = [
                'fecha' => $fecha,
                'inicio' => $inicio,
                'fin' => $fin,
                'cantidad_personas' => $cantidadPersonas,
                'ubicacion' => $ubicacion,
                'estado' => 'confirmada',
            ];

            // Edición: se reescribe la misma fila (conserva id y user_id) y
            // sync() reemplaza las mesas viejas por las nuevas.
            if ($reservaExistente !== null) {
                $reservaExistente->update($atributos);
                $reservaExistente->mesas()->sync($idsOrdenados);

                return $reservaExistente->load('mesas');
            }

            $reserva = Reserva::create($atributos + ['user_id' => $user->id]);

            $reserva->mesas()->attach($idsOrdenados);

            return $reserva->load('mesas');
        });

        if ($resultado !== null) {
            $this->disponibilidad->invalidar($ubicacion, $fecha);

            return $resultado;
        }

        // Hubo un conflicto de último momento (carrera entre dos requests).
        // El caché quedó desactualizado: se invalida y se reintenta la
        // búsqueda en esta misma ubicación con datos frescos.
        $this->disponibilidad->invalidar($ubicacion, $fecha);

        if ($intentosRestantes <= 0) {
            return null;
        }

        return $this->intentarReservarEnUbicacion(
            $user, $ubicacion, $fecha, $inicio, $fin, $cantidadPersonas,
            $intentosRestantes - 1, $reservaExistente
        );
    }

    private function hayConflictoReal(array $mesaIds, Carbon $inicio, Carbon $fin): bool
    {
        return DB::table('reserva_mesa')
            ->join('reservas', 'reservas.id', '=', 'reserva_mesa.reserva_id')
            ->whereIn('reserva_mesa.mesa_id', $mesaIds)
            ->where('reservas.estado', 'confirmada')
            ->where('reservas.inicio', '<', $fin)
            ->where('reservas.fin', '>', $inicio)
            ->exists();
    }

    /**
     * @return Collection<int, Mesa>
     */
    private function mesasDisponiblesSegunCache(string $ubicacion, string $fecha, Carbon $inicio, Carbon $fin): Collection
    {
        $mesas = Mesa::query()
            ->where('ubicacion', $ubicacion)
            ->orderBy('capacidad')
            ->get();

        $ocupados = $this->disponibilidad->intervalosOcupados($ubicacion, $fecha);

        $idsOcupados = collect($ocupados)
            ->filter(fn (array $intervalo) => Carbon::parse($intervalo['inicio'])->lt($fin)
                && Carbon::parse($intervalo['fin'])->gt($inicio))
            ->pluck('mesa_id')
            ->unique();

        return $mesas->reject(fn (Mesa $mesa) => $idsOcupados->contains($mesa->id))->values();
    }

    /**
     * Busca, entre las mesas disponibles, la combinación de hasta
     * MAXIMO_MESAS_POR_RESERVA mesas que cubra $cantidadPersonas usando la
     * menor cantidad de mesas posible y, a igualdad de cantidad, la que
     * menos capacidad desperdicia.
     *
     * @param Collection<int, Mesa> $mesas
     * @return array<int, Mesa>|null
     */
    private function mejorCombinacion(Collection $mesas, int $cantidadPersonas): ?array
    {
        $mejor = null;
        $mejorPuntaje = null;

        for ($tamano = 1; $tamano <= self::MAXIMO_MESAS_POR_RESERVA; $tamano++) {
            foreach ($this->combinaciones($mesas->all(), $tamano) as $combo) {
                $capacidadTotal = array_sum(array_map(fn (Mesa $m) => $m->capacidad, $combo));

                if ($capacidadTotal < $cantidadPersonas) {
                    continue;
                }

                $puntaje = [$tamano, $capacidadTotal - $cantidadPersonas];

                if ($mejorPuntaje === null || $puntaje < $mejorPuntaje) {
                    $mejorPuntaje = $puntaje;
                    $mejor = $combo;
                }
            }

            if ($mejor !== null) {
                break; // Un tamaño menor siempre es preferible; no seguir probando.
            }
        }

        return $mejor;
    }

    /**
     * Generador de combinaciones de tamaño $r sobre $items, sin repetición
     * (algoritmo clásico de "siguiente combinación" en orden lexicográfico).
     *
     * @return \Generator<int, array>
     */
    private function combinaciones(array $items, int $r): \Generator
    {
        $n = count($items);

        if ($r === 0 || $r > $n) {
            return;
        }

        $indices = range(0, $r - 1);

        while (true) {
            yield array_map(fn ($i) => $items[$i], $indices);

            $i = $r - 1;
            while ($i >= 0 && $indices[$i] === $i + $n - $r) {
                $i--;
            }

            if ($i < 0) {
                break;
            }

            $indices[$i]++;
            for ($j = $i + 1; $j < $r; $j++) {
                $indices[$j] = $indices[$j - 1] + 1;
            }
        }
    }

    /**
     * Cota superior "estructural": la mayor capacidad combinable uniendo
     * hasta MAXIMO_MESAS_POR_RESERVA mesas dentro de una misma ubicación,
     * la mejor ubicación posible, sin considerar disponibilidad. Sirve para
     * distinguir "no hay lugar ahora" de "nunca va a entrar, es demasiada
     * gente para nuestra política de máximo 3 mesas".
     *
     * Pública porque el panel la usa como tope del slider de cantidad de
     * personas: es el mismo número con el que se compara acá, así que el
     * extremo derecho del slider es el último valor que la API puede llegar
     * a aceptar en vez de un máximo inventado.
     */
    public function capacidadMaximaPosiblePorUbicacion(): int
    {
        return (int) Mesa::query()
            ->get()
            ->groupBy('ubicacion')
            ->map(fn (Collection $mesas) => self::capacidadCombinable($mesas))
            ->max();
    }

    /**
     * Cuánta gente entra, como mucho, uniendo mesas de este conjunto: la suma
     * de las MAXIMO_MESAS_POR_RESERVA más grandes.
     *
     * Es la contracara barata de mejorCombinacion(): no dice *qué* mesas usar,
     * pero decide sin explorar combinaciones si existe alguna que alcance
     * (si no llegan las 3 más grandes, no llega ninguna; si llegan, esa misma
     * ya es una combinación válida). DisponibilidadService la usa para
     * responder "¿hay lugar?" en cientos de slots sin hacer el trabajo
     * completo de asignación, con la garantía de que las dos coinciden.
     *
     * @param Collection<int, Mesa> $mesas
     */
    public static function capacidadCombinable(Collection $mesas): int
    {
        return (int) $mesas->sortByDesc('capacidad')
            ->take(self::MAXIMO_MESAS_POR_RESERVA)
            ->sum('capacidad');
    }
}
