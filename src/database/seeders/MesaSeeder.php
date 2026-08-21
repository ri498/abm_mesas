<?php

namespace Database\Seeders;

use App\Models\Mesa;
use Illuminate\Database\Seeder;

/**
 * Datos de ejemplo para poder probar el punto 3 y 4 sin depender del ABM
 * del punto 1 (que quedó fuera del alcance de esta entrega).
 */
class MesaSeeder extends Seeder
{
    public function run(): void
    {
        $porUbicacion = [
            'A' => [2, 2, 4, 4, 6],
            'B' => [2, 4, 4, 6, 8],
            'C' => [2, 2, 4, 4],
            'D' => [4, 4, 6, 6, 10],
        ];

        foreach ($porUbicacion as $ubicacion => $capacidades) {
            foreach ($capacidades as $numero => $capacidad) {
                Mesa::updateOrCreate(
                    ['ubicacion' => $ubicacion, 'numero' => $numero + 1],
                    ['capacidad' => $capacidad],
                );
            }
        }
    }
}
