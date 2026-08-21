<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ubicaciones válidas del salón. Se define acá (y no como texto libre)
     * porque el punto 3 depende de un orden fijo ("por orden") para asignar
     * ubicación automáticamente: A -> B -> C -> D.
     */
    public function up(): void
    {
        Schema::create('mesas', function (Blueprint $table) {
            $table->id();
            $table->enum('ubicacion', ['A', 'B', 'C', 'D']);
            $table->unsignedSmallInteger('numero');
            $table->unsignedTinyInteger('capacidad');
            $table->timestamps();

            // El número de mesa es único dentro de cada ubicación (A1, A2, B1, ...).
            $table->unique(['ubicacion', 'numero']);

            // La asignación automática filtra "mesas de esta ubicación ordenadas
            // por capacidad" constantemente: este índice compuesto lo optimiza.
            $table->index(['ubicacion', 'capacidad']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesas');
    }
};
