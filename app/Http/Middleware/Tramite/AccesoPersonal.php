<?php

namespace App\Http\Middleware\Tramite;

use Closure;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rutas del personal del módulo. Exige la sesión de SIEPG (guard "usuario") y pertenecer a alguna área
 * del trámite, y deja ese guard como el de la petición: así $request->user(), @can, ->can() de las rutas
 * y $this->authorize() de Livewire usan al usuario de SIEPG. A quien ingresó bien pero no está en ningún
 * área se lo explica una página (App\Exceptions\Tramite\PaginasDeError).
 *
 * Implementa AuthenticatesRequests para que Laravel lo ordene antes de Authorize (->can()), y está
 * en el middleware persistente de Livewire (ver TramiteServiceProvider).
 */
class AccesoPersonal implements AuthenticatesRequests
{
    public const GUARD = 'usuario';

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard(self::GUARD)->check()) {
            abort_if($request->expectsJson(), 401);

            return redirect()->route('login');
        }

        Auth::shouldUse(self::GUARD);

        abort_unless(Gate::allows('tramite.personal'), 403, 'No perteneces a ninguna área del trámite documentario.');

        return $next($request);
    }
}
