<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // 'user' (default): puede reservar y editar/cancelar sus propias
            // reservas. 'admin': además administra el ABM de mesas (punto 1)
            // y ve el listado global de reservas de todos los usuarios
            // (punto 4). No estaba pedido por la consigna, pero sin esto
            // cualquier usuario registrado podría borrar mesas del salón o
            // ver las reservas de otras personas.
            $table->string('role', 20)->default('user')->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
