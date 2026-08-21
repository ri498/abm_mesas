<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe una ruta a usuarios con role=admin: ABM de mesas (punto 1) y
 * listado global de reservas (punto 4). Se registra bajo el alias 'admin'
 * en bootstrap/app.php.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! $request->user()->isAdmin()) {
            abort(403, 'Esta acción requiere permisos de administrador.');
        }

        return $next($request);
    }
}
