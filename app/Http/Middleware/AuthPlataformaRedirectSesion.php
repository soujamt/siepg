<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthPlataformaRedirectSesion
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Con la sesion abierta va a su inicio (volver a la pagina anterior daba vueltas sin fin si esa
        // pagina mandaba al login)
        if (auth('plataforma')->check()) {
            return redirect()->route('plataforma.inicio');
        }
        return $next($request);
    }
}
