<?php

use App\Services\ReservaService;
use Illuminate\Support\Facades\Route;

// Panel de prueba con Bootstrap para los endpoints de la API (mesas,
// registro/login, reservas y listado). Consume /api/* con fetch() desde
// el navegador — ver resources/views/panel.blade.php.
Route::get('/', function (ReservaService $reservaService) {
    // Tope del slider de "cantidad de personas". Sale del mismo cálculo que
    // usa la API para rechazar por "no entra nunca", así que el extremo
    // derecho del slider es el último valor aceptable y no un número
    // inventado. El piso de 1 es para el caso degenerado de no tener mesas
    // cargadas: sin él, max quedaría en 0 y el control saldría roto.
    return view('panel', [
        'capacidadMaxima' => max(1, $reservaService->capacidadMaximaPosiblePorUbicacion()),
    ]);
});
