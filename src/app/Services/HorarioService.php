<?php

namespace App\Services;

use App\Exceptions\ReservaInvalidaException;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

/**
 * Valida la ventana horaria de una reserva.
 *
 * Reglas del enunciado:
 *  - Lunes a viernes: 10:00 a 24:00
 *  - Sábado: 22:00 a 02:00 (del domingo)
 *  - Domingo: 12:00 a 16:00
 *  - Se puede reservar hasta 15 minutos antes del inicio (antelación mínima)
 *
 * Asunción de diseño (documentada también en DESIGN.md): el enunciado no
 * aclara si el *fin* de la reserva (inicio + 2hs por defecto) puede
 * exceder el horario de cierre. Se optó por NO permitirlo: una reserva de
 * las 23:00 un viernes terminaría 01:00, ya fuera de atención y encima
 * mezclada con la ventana especial del sábado, lo cual no tiene sentido
 * operativo para un restaurante. Por eso se valida que inicio Y fin caigan
 * dentro de la misma ventana de atención.
 */
class HorarioService
{
    public const DURACION_DEFAULT_MINUTOS = 120;
    public const ANTELACION_MINIMA_MINUTOS = 15;

    /**
     * Granularidad de la grilla de horarios que se *ofrece*. No es una regla
     * de negocio: validar() sigue aceptando cualquier HH:MM que caiga en la
     * ventana. Solo define los inicios que enumera slotsDe(), o sea lo que el
     * panel muestra como opciones y lo que la disponibilidad calcula.
     */
    public const PASO_SLOT_MINUTOS = 30;

    /**
     * @throws ReservaInvalidaException
     */
    public function validar(Carbon|CarbonImmutable $inicio, Carbon|CarbonImmutable $fin, Carbon|CarbonImmutable|null $ahora = null): void
    {
        $ahora ??= Carbon::now();

        $minutosHastaInicio = ($inicio->getTimestamp() - $ahora->getTimestamp()) / 60;

        if ($minutosHastaInicio < self::ANTELACION_MINIMA_MINUTOS) {
            throw ReservaInvalidaException::antelacionInsuficiente(self::ANTELACION_MINIMA_MINUTOS);
        }

        [$aperturaInicio, $aperturaFin] = $this->ventanaPara($inicio);

        if ($inicio->lt($aperturaInicio) || $inicio->gte($aperturaFin)) {
            throw ReservaInvalidaException::horarioFueraDeAtencion(
                "el local atiende de {$aperturaInicio->format('D H:i')} a {$aperturaFin->format('H:i')} para ese día"
            );
        }

        if ($fin->gt($aperturaFin)) {
            throw ReservaInvalidaException::horarioFueraDeAtencion(
                'la reserva (con la duración por defecto de 2 horas) excede el horario de cierre'
            );
        }
    }

    /**
     * ¿Es válido empezar una reserva en $inicio? Misma pregunta que validar(),
     * pero como booleano.
     *
     * Se implementa llamando a validar() y atrapando la excepción, en vez de
     * repetir las comparaciones: así no hay dos versiones de las reglas que
     * se puedan desincronizar. Es control de flujo por excepción a propósito
     * y el costo no importa acá (a lo sumo 48 llamadas por día).
     */
    public function esInicioValido(Carbon|CarbonImmutable $inicio, Carbon|CarbonImmutable|null $ahora = null): bool
    {
        try {
            $this->validar($inicio, $inicio->copy()->addMinutes(self::DURACION_DEFAULT_MINUTOS), $ahora);

            return true;
        } catch (ReservaInvalidaException) {
            return false;
        }
    }

    /**
     * Inicios válidos de una fecha, en pasos de PASO_SLOT_MINUTOS.
     *
     * Espejo exacto de `slotsPara()` en `panel.blade.php` (el panel tiene que
     * poder armar la grilla sin pedirle nada al server); la matriz de bordes
     * que las dos implementaciones comparten está en HorarioServiceTest y en
     * tests/js/horarios.test.mjs.
     *
     * Ojo con el domingo: puede tener dos tramos (la cola del sábado a las
     * 00:00 y su propia ventana de 12 a 16), así que se recorre el día entero
     * y se pregunta por cada slot en vez de asumir un solo rango contiguo.
     *
     * @return array<int, string> HH:MM en orden ascendente
     */
    public function slotsDe(string $fecha, Carbon|CarbonImmutable|null $ahora = null): array
    {
        $medianoche = Carbon::parse($fecha)->startOfDay();
        $slots = [];

        for ($minutos = 0; $minutos < 24 * 60; $minutos += self::PASO_SLOT_MINUTOS) {
            $inicio = $medianoche->copy()->addMinutes($minutos);

            if ($this->esInicioValido($inicio, $ahora)) {
                $slots[] = $inicio->format('H:i');
            }
        }

        return $slots;
    }

    /**
     * Devuelve [aperturaInicio, aperturaFin] como instantes concretos que
     * contienen a $inicio, resolviendo el caso especial del sábado
     * (22:00 a 02:00 del domingo) incluyendo su cola de madrugada.
     *
     * @return array{0: Carbon|CarbonImmutable, 1: Carbon|CarbonImmutable}
     */
    private function ventanaPara(Carbon|CarbonImmutable $inicio): array
    {
        $fecha = $inicio->copy()->startOfDay();
        $diaSemana = $fecha->dayOfWeekIso; // 1 = lunes ... 7 = domingo

        return match (true) {
            // Lunes a viernes: 10:00 - 24:00 (medianoche del día siguiente)
            $diaSemana >= 1 && $diaSemana <= 5 => [
                $fecha->copy()->setTime(10, 0),
                $fecha->copy()->addDay()->startOfDay(),
            ],

            // Sábado: 22:00 - 02:00 del domingo siguiente
            $diaSemana === 6 => [
                $fecha->copy()->setTime(22, 0),
                $fecha->copy()->addDay()->setTime(2, 0),
            ],

            // Domingo de madrugada (00:00-02:00): en realidad es la cola de
            // la ventana abierta el sábado a la noche.
            $diaSemana === 7 && $inicio->hour < 2 => [
                $fecha->copy()->subDay()->setTime(22, 0),
                $fecha->copy()->setTime(2, 0),
            ],

            // Domingo: 12:00 - 16:00
            default => [
                $fecha->copy()->setTime(12, 0),
                $fecha->copy()->setTime(16, 0),
            ],
        };
    }
}
