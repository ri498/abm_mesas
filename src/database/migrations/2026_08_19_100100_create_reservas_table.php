<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->date('fecha');
            $table->dateTime('inicio'); // fecha + hora de inicio combinadas
            $table->dateTime('fin');    // inicio + duración (2h por defecto)

            $table->unsignedTinyInteger('cantidad_personas');

            // La ubicación queda "aplanada" acá (además de estar implícita en
            // las mesas asignadas) porque el listado del punto 4 agrupa por
            // ubicación en una sola consulta: tenerla en `reservas` evita un
            // JOIN extra solo para filtrar/agrupar por ubicación.
            $table->enum('ubicacion', ['A', 'B', 'C', 'D']);

            $table->enum('estado', ['confirmada', 'cancelada'])->default('confirmada');

            $table->timestamps();

            // El listado por fecha (punto 4) filtra por fecha y agrupa por
            // ubicación: este índice compuesto cubre ambos accesos.
            $table->index(['fecha', 'ubicacion']);

            // El chequeo de solapamiento de horarios consulta por rango de
            // fecha+hora constantemente.
            $table->index(['fecha', 'inicio', 'fin']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservas');
    }
};
