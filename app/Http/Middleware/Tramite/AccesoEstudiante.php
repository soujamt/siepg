<?php

namespace App\Http\Middleware\Tramite;

use Closure;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rutas del estudiante en el módulo. Exige la sesión de la plataforma (guard "plataforma") y deja ese
 * guard como el de la petición, igual que AccesoPersonal para el personal.
 */
class AccesoEstudiante implements AuthenticatesRequests
{
    public const GUARD = 'plataforma';

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard(self::GUARD)->check()) {
            abort_if($request->expectsJson(), 401);

            return redirect()->route('plataforma.login');
        }

        Auth::shouldUse(self::GUARD);

        return $next($request);
    }
}
