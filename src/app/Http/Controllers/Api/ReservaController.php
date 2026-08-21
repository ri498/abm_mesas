<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReservaRequest;
use App\Models\Reserva;
use App\Services\DisponibilidadCacheService;
use App\Services\ListadoReservasService;
use App\Services\ReservaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReservaController extends Controller
{
    public function __construct(
        private readonly ReservaService $reservaService,
        private readonly ListadoReservasService $listadoReservasService,
    ) {
    }

    /**
     * POST /api/reservas
     * Punto 3: crea una reserva aplicando horarios, unión de mesas (máx. 3,
     * misma ubicación), asignación automática de ubicación "por orden" y
     * antelación mínima de 15 minutos.
     */
    public function store(StoreReservaRequest $request): JsonResponse
    {
        $datos = $request->validated();

        $reserva = $this->reservaService->reservar(
            user: $request->user(),
            fecha: $datos['fecha'],
            horaInicio: $datos['hora'],
            cantidadPersonas: $datos['cantidad_personas'],
        );

        return response()->json([
            'data' => $this->formatearReserva($reserva),
        ], 201);
    }

    /**
     * GET /api/reservas?desde=YYYY-MM-DD&hasta=YYYY-MM-DD
     * Punto 4: listado por rango de fechas (inclusivo en ambos extremos)
     * agrupado por ubicación (sección), con las mesas de cada reserva,
     * resuelto en una sola consulta SQL. Solo admin (ver rutas): expone
     * reservas de todos los usuarios.
     *
     * `?fecha=YYYY-MM-DD` se sigue aceptando como atajo de un solo día
     * (equivale a desde=hasta=fecha).
     */
    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'desde' => ['required_without:fecha', 'nullable', 'date_format:Y-m-d'],
            'hasta' => ['required_without:fecha', 'nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);

        $desde = $datos['desde'] ?? $datos['fecha'];
        $hasta = $datos['hasta'] ?? $desde;

        return response()->json([
            'desde' => $desde,
            'hasta' => $hasta,
            'data' => $this->listadoReservasService->porRango($desde, $hasta),
        ]);
    }

    /**
     * GET /api/mis-reservas
     * No estaba en la consigna: reservas del usuario logueado, para poder
     * editarlas o cancelarlas desde el panel sin depender del listado
     * global (que es solo para admin).
     */
    public function misReservas(Request $request): JsonResponse
    {
        $reservas = Reserva::with('mesas')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('fecha')
            ->orderByDesc('inicio')
            ->get();

        return response()->json([
            'data' => $reservas->map(fn (Reserva $r) => $this->formatearReserva($r))->values(),
        ]);
    }

    /**
     * PUT /api/reservas/{reserva}
     * No estaba en la consigna: permite modificar fecha/hora/cantidad de
     * una reserva propia (o, si es admin, de cualquier usuario). Reaplica
     * todas las reglas del punto 3 sobre los datos nuevos.
     */
    public function update(StoreReservaRequest $request, Reserva $reserva): JsonResponse
    {
        Gate::authorize('update', $reserva);

        if ($reserva->estado === 'cancelada') {
            return response()->json(['message' => 'No se puede modificar una reserva cancelada.'], 422);
        }

        $datos = $request->validated();

        $actualizada = $this->reservaService->actualizar(
            reserva: $reserva,
            fecha: $datos['fecha'],
            horaInicio: $datos['hora'],
            cantidadPersonas: $datos['cantidad_personas'],
        );

        return response()->json(['data' => $this->formatearReserva($actualizada)]);
    }

    /**
     * DELETE /api/reservas/{reserva}
     * No estaba en la consigna: cancela (no borra físicamente, para no
     * perder trazabilidad) una reserva propia o, si es admin, de cualquier
     * usuario.
     */
    public function destroy(Reserva $reserva): JsonResponse
    {
        Gate::authorize('delete', $reserva);

        if ($reserva->estado === 'cancelada') {
            return response()->json(['message' => 'La reserva ya estaba cancelada.'], 422);
        }

        $reserva->update(['estado' => 'cancelada']);
        app(DisponibilidadCacheService::class)->invalidar($reserva->ubicacion, $reserva->fecha->format('Y-m-d'));

        return response()->json(['message' => 'Reserva cancelada correctamente.']);
    }

    private function formatearReserva(Reserva $reserva): array
    {
        return [
            'id' => $reserva->id,
            'fecha' => $reserva->fecha->format('Y-m-d'),
            'inicio' => $reserva->inicio->format('Y-m-d H:i'),
            'fin' => $reserva->fin->format('Y-m-d H:i'),
            'cantidad_personas' => $reserva->cantidad_personas,
            'ubicacion' => $reserva->ubicacion,
            'estado' => $reserva->estado,
            'mesas' => $reserva->mesas->pluck('numero')->values(),
        ];
    }
}
