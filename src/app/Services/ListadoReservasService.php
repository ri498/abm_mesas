<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Punto 4: listado de reservas de un rango de fechas, agrupado por ubicación
 * ("sección" — el enunciado no define ese término aparte de "Ubicación
 * [A,B,C,D]", así que se asume que se refiere a lo mismo, ver DESIGN.md),
 * incluyendo qué mesas tiene cada reserva.
 *
 * Se resuelve con UNA sola consulta SQL: JOIN reservas -> reserva_mesa ->
 * mesas -> users, agregando los números de mesa con GROUP_CONCAT. Evita el
 * clásico N+1 de traer las reservas y después, por cada una, otra consulta para sus
 * mesas (o incluso el eager-load de Eloquent, que sería 2 consultas en vez
 * de 1). El agrupamiento final por ubicación se hace en PHP sobre el
 * resultado ya traído, sin pegarle de nuevo a la base.
 */
class ListadoReservasService
{
    /**
     * Atajo para un solo día (equivale a un rango de un día).
     *
     * @return array<string, array<int, array{
     *     id:int, fecha:string, inicio:string, fin:string, cantidad_personas:int,
     *     usuario:array{id:int, nombre:string, email:string}, mesas:array<int, int>
     * }>>
     */
    public function porFecha(string $fecha): array
    {
        return $this->porRango($fecha, $fecha);
    }

    /**
     * Rango inclusivo en ambos extremos: las reservas de `$desde` y las de
     * `$hasta` entran en el resultado.
     *
     * @return array<string, array<int, array{
     *     id:int, fecha:string, inicio:string, fin:string, cantidad_personas:int,
     *     usuario:array{id:int, nombre:string, email:string}, mesas:array<int, int>
     * }>>
     */
    public function porRango(string $desde, string $hasta): array
    {
        $filas = DB::select(<<<'SQL'
            SELECT
                r.id,
                DATE(r.fecha) AS fecha,
                r.inicio,
                r.fin,
                r.cantidad_personas,
                r.ubicacion,
                u.id AS usuario_id,
                u.name AS usuario_nombre,
                u.email AS usuario_email,
                GROUP_CONCAT(m.numero) AS mesas_numeros
            FROM reservas r
            INNER JOIN reserva_mesa rm ON rm.reserva_id = r.id
            INNER JOIN mesas m ON m.id = rm.mesa_id
            INNER JOIN users u ON u.id = r.user_id
            WHERE DATE(r.fecha) BETWEEN ? AND ?
              AND r.estado = 'confirmada'
            GROUP BY r.id, DATE(r.fecha), r.inicio, r.fin, r.cantidad_personas, r.ubicacion, u.id, u.name, u.email
            ORDER BY r.ubicacion ASC, r.inicio ASC
        SQL, [$desde, $hasta]);

        $agrupadoPorUbicacion = [];

        foreach ($filas as $fila) {
            $agrupadoPorUbicacion[$fila->ubicacion][] = [
                'id' => (int) $fila->id,
                'fecha' => $fila->fecha,
                'inicio' => $fila->inicio,
                'fin' => $fila->fin,
                'cantidad_personas' => (int) $fila->cantidad_personas,
                'usuario' => [
                    'id' => (int) $fila->usuario_id,
                    'nombre' => $fila->usuario_nombre,
                    'email' => $fila->usuario_email,
                ],
                'mesas' => collect(explode(',', $fila->mesas_numeros))->map(fn ($n) => (int) $n)->sort()->values()->all(),
            ];
        }

        return $agrupadoPorUbicacion;
    }
}
