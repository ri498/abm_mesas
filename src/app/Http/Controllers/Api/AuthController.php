<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Punto 2: registro de usuarios. Devuelve el token ya listo para usar,
     * así el usuario queda logueado apenas se registra.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $datos = $request->validated();

        // 'role' nunca se toma del request (no está en $fillable ni en las
        // reglas de validación): todo el que se registra queda como 'user'
        // común. Un admin se promueve a mano (seeder o UPDATE directo).
        $user = User::create([
            'name' => $datos['name'],
            'email' => $datos['email'],
            'password' => Hash::make($datos['password']),
        ]);

        return response()->json([
            'data' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role],
            'token' => $user->createToken('api')->plainTextToken,
        ], 201);
    }

    /**
     * Punto 2: login de usuarios.
     */
    public function login(Request $request): JsonResponse
    {
        $credenciales = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credenciales['email'])->first();

        if (! $user || ! Hash::check($credenciales['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Credenciales inválidas.'],
            ]);
        }

        return response()->json([
            'data' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role],
            'token' => $user->createToken('api')->plainTextToken,
        ]);
    }
}
