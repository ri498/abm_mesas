<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Excepción base para cualquier violación de las reglas de negocio de una
 * reserva (horario inválido, sin disponibilidad, límite de mesas, etc.).
 * Se traduce directamente a una respuesta 422 en la API.
 */
class ReservaInvalidaException extends Exception
{
    public static function horarioFueraDeAtencion(string $detalle): self
    {
        return new self("Horario fuera de atención: {$detalle}");
    }

    public static function antelacionInsuficiente(int $minutosMinimos): self
    {
        return new self("Las reservas deben hacerse con al menos {$minutosMinimos} minutos de anticipación.");
    }

    public static function sinDisponibilidad(): self
    {
        return new self('No hay mesas disponibles que cumplan la reserva solicitada en ninguna ubicación.');
    }

    public static function capacidadExcedeLimiteDeMesas(int $maximo): self
    {
        return new self("La cantidad de personas solicitada no puede cubrirse uniendo como máximo {$maximo} mesas.");
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
        ], 422);
    }
}
