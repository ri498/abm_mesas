<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reserva;
use App\Services\DisponibilidadService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * No estaba en la consigna: existe para que el panel pueda mostrar, antes de
 * reservar, qué días y qué horarios tienen lugar para la cantidad de personas
 * elegida (el punto verde del calendario y los chips de horario).
 *
 * Es solo de lectura y consultivo: lo que dice acá puede quedar viejo un
 * segundo después. La reserva se sigue decidiendo en POST /api/reservas, con
 * lock y revalidación contra la base.
 */
class DisponibilidadController extends Controller
{
    /**
     * Tope del rango consultable. Un mes de calendario entra holgado; el
     * límite está para que nadie pida cinco años de una y ponga al servidor a
     * recorrer slots de a miles.
     */
    private const MAXIMO_DIAS_DE_RANGO = 62;

    public function __construct(
        private readonly DisponibilidadService $disponibilidadService,
    ) {
    }

    /**
     * GET /api/disponibilidad?desde=YYYY-MM-DD&hasta=YYYY-MM-DD&cantidad_personas=N
     *
     * `?fecha=YYYY-MM-DD` funciona como atajo de un solo día, igual que en el
     * listado del punto 4.
     *
     * Devuelve, por fecha, el estado del día (`disponible` / `lleno` /
     * `cerrado`) y la lista de horarios con un booleano por cada uno.
     */
    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'desde' => ['required_without:fecha', 'nullable', 'date_format:Y-m-d'],
            'hasta' => ['required_without:fecha', 'nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'cantidad_personas' => ['required', 'integer', 'min:1'],
            'excepto_reserva' => ['nullable', 'integer', 'exists:reservas,id'],
        ]);

        $desde = $datos['desde'] ?? $datos['fecha'];
        $hasta = $datos['hasta'] ?? $desde;
        // Viene del query string, así que llega como texto aunque valide como
        // entero: se convierte para no devolver "4" en vez de 4.
        $cantidadPersonas = (int) $datos['cantidad_personas'];

        if ($this->diasEntre($desde, $hasta) > self::MAXIMO_DIAS_DE_RANGO) {
            return response()->json([
                'message' => 'El rango no puede superar los '.self::MAXIMO_DIAS_DE_RANGO.' días.',
            ], 422);
        }

        // Ignorar una reserva como ocupante es, en los hechos, mirar el salón
        // como quedaría si esa reserva no existiera: solo puede pedirlo quien
        // podría editarla.
        $exceptoReservaId = $datos['excepto_reserva'] ?? null;

        if ($exceptoReservaId !== null) {
            Gate::authorize('update', Reserva::findOrFail($exceptoReservaId));
        }

        return response()->json([
            'desde' => $desde,
            'hasta' => $hasta,
            'cantidad_personas' => $cantidadPersonas,
            'data' => $this->disponibilidadService->porRango(
                $desde,
                $hasta,
                $cantidadPersonas,
                $exceptoReservaId,
            ),
        ]);
    }

    private function diasEntre(string $desde, string $hasta): int
    {
        return (int) Carbon::parse($desde)->startOfDay()
            ->diffInDays(Carbon::parse($hasta)->startOfDay()) + 1;
    }
}
