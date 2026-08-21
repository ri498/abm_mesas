<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pivot reserva <-> mesa. Es N:N (hasta 3 mesas por reserva) porque el
     * punto 3 permite unir mesas dentro de una misma ubicación.
     */
    public function up(): void
    {
        Schema::create('reserva_mesa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reserva_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mesa_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['reserva_id', 'mesa_id']);

            // El query optimizado del punto 4 hace JOIN reservas->reserva_mesa
            // filtrando/agrupando por reserva_id; y la validación de
            // disponibilidad filtra por mesa_id para ver qué reservas tiene
            // una mesa puntual.
            $table->index('mesa_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reserva_mesa');
    }
};
