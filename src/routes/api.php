<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DisponibilidadController;
use App\Http\Controllers\Api\MesaController;
use App\Http\Controllers\Api\ReservaController;
use Illuminate\Support\Facades\Route;

// Punto 2
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    // Punto 3: cualquier usuario logueado puede reservar y gestionar sus
    // propias reservas. La autorización "propia vs. de otro usuario" se
    // resuelve en el controller con ReservaPolicy, no acá con middleware.
    Route::post('/reservas', [ReservaController::class, 'store']);
    Route::get('/mis-reservas', [ReservaController::class, 'misReservas']);
    Route::put('/reservas/{reserva}', [ReservaController::class, 'update']);
    Route::delete('/reservas/{reserva}', [ReservaController::class, 'destroy']);

    // Disponibilidad para armar el selector de reserva del panel (qué días y
    // qué horarios tienen lugar). Solo lectura y para el propio usuario que
    // está por reservar, así que no es exclusiva de admin.
    Route::get('/disponibilidad', [DisponibilidadController::class, 'index']);

    // Punto 1 (ABM de mesas) y punto 4 (listado global de reservas): solo
    // administradores. No estaba especificado en la consigna quién puede
    // dar de alta/baja mesas o ver las reservas de todos los usuarios, pero
    // dejarlo abierto a cualquier cliente registrado permitiría que borre
    // mesas del salón o vea reservas ajenas.
    Route::middleware('admin')->group(function () {
        Route::apiResource('mesas', MesaController::class);
        Route::get('/reservas', [ReservaController::class, 'index']);
    });
});
