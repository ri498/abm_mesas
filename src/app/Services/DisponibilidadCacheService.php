<?php

namespace App\Services;

use App\Models\Reserva;
use Illuminate\Support\Facades\Cache;

/**
 * Cachea en memoria (Redis) la disponibilidad de mesas por ubicación+fecha.
 *
 * Diseño: el caché es un *acelerador de lectura*, no la fuente de verdad.
 * ReservaService lo usa para descartar rápido ubicaciones/combinaciones sin
 * pegarle a la base en cada intento, pero la escritura final (creación de la
 * reserva) siempre revalida contra la base de datos dentro de una
 * transacción con locking — así se evita el caso clásico de dos requests
 * simultáneos leyendo el mismo caché "libre" y pisándose la reserva.
 * Por eso, en vez de intentar mantener el caché sincronizado a mano
 * (agregar/quitar intervalos), se invalida (forget) apenas se confirma una
 * reserva nueva: la próxima lectura lo repuebla solo, con datos frescos.
 */
class DisponibilidadCacheService
{
    // TTL alto a propósito: la consistencia la garantiza la invalidación en
    // cada escritura, no el vencimiento por tiempo.
    private const TTL_SEGUNDOS = 3600;

    /**
     * Intervalos ya reservados por mesa, para una ubicación y fecha dadas.
     *
     * @return array<int, array{mesa_id:int, inicio:string, fin:string}>
     */
    public function intervalosOcupados(string $ubicacion, string $fecha): array
    {
        return Cache::remember(
            $this->clave($ubicacion, $fecha),
            self::TTL_SEGUNDOS,
            fn () => $this->consultarDesdeBaseDeDatos($ubicacion, $fecha)
        );
    }

    public function invalidar(string $ubicacion, string $fecha): void
    {
        Cache::forget($this->clave($ubicacion, $fecha));
    }

    private function clave(string $ubicacion, string $fecha): string
    {
        return "disponibilidad:{$ubicacion}:{$fecha}";
    }

    /**
     * @return array<int, array{mesa_id:int, inicio:string, fin:string}>
     */
    private function consultarDesdeBaseDeDatos(string $ubicacion, string $fecha): array
    {
        return Reserva::query()
            ->join('reserva_mesa', 'reserva_mesa.reserva_id', '=', 'reservas.id')
            ->where('reservas.ubicacion', $ubicacion)
            ->where('reservas.fecha', $fecha)
            ->where('reservas.estado', 'confirmada')
            ->select(['reserva_mesa.mesa_id', 'reservas.inicio', 'reservas.fin'])
            ->get()
            ->map(fn ($fila) => [
                'mesa_id' => (int) $fila->mesa_id,
                'inicio' => (string) $fila->inicio,
                'fin' => (string) $fila->fin,
            ])
            ->all();
    }
}
