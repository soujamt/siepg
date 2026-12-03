<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthUsuarioRedirectSesion
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Con la sesion abierta va a su inicio. Volver a la pagina anterior parecia no hacer nada (o daba
        // vueltas sin fin) cuando esa pagina mandaba al login, como el boton "Ir al login" del registro
        if (auth('usuario')->check()) {
            $ruta = auth('usuario')->user()->rutaInicio();
            if ($ruta) {
                return redirect()->route($ruta);
            }
        }
        return $next($request);
    }
}
