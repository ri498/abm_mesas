<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMesaRequest;
use App\Http\Requests\UpdateMesaRequest;
use App\Models\Mesa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Punto 1: ABM de Mesas (Ubicación, Número de mesa, cantidad de personas).
 */
class MesaController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Mesa::orderBy('ubicacion')->orderBy('numero')->get(),
        ]);
    }

    public function store(StoreMesaRequest $request): JsonResponse
    {
        $mesa = Mesa::create($request->validated());

        return response()->json(['data' => $mesa], 201);
    }

    public function show(Mesa $mesa): JsonResponse
    {
        return response()->json(['data' => $mesa]);
    }

    public function update(UpdateMesaRequest $request, Mesa $mesa): JsonResponse
    {
        $mesa->update($request->validated());

        return response()->json(['data' => $mesa->fresh()]);
    }

    public function destroy(Mesa $mesa): Response|JsonResponse
    {
        // No se puede borrar una mesa con reservas confirmadas: perdería la
        // trazabilidad de reservas ya hechas (y podría romper reservas que
        // unen esta mesa con otras).
        if ($mesa->reservas()->where('estado', 'confirmada')->exists()) {
            return response()->json([
                'message' => 'No se puede eliminar una mesa con reservas confirmadas asociadas.',
            ], 422);
        }

        $mesa->delete();

        return response()->noContent();
    }
}
