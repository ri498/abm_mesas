<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // 'role' no está en $fillable a propósito (para que ningún request
        // pueda auto-asignarse admin), así que acá se setea por asignación
        // directa de atributo en vez de por el array de updateOrCreate —
        // fill()/updateOrCreate() respetan $fillable y lo ignorarían en
        // silencio.
        $admin = User::firstOrNew(['email' => 'admin@abmmesas.test']);
        $admin->name = 'Admin';
        $admin->password = Hash::make('password');
        $admin->role = 'admin';
        $admin->save();

        $demo = User::firstOrNew(['email' => 'demo@abmmesas.test']);
        $demo->name = 'Demo';
        $demo->password = Hash::make('password');
        $demo->role = 'user';
        $demo->save();
    }
}
