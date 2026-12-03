<?php

namespace App\Services\Tramite;

use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Http\Middleware\Tramite\AccesoPersonal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * "Salir" del trámite cuando el token del formulario ya no sirve: la sesión venció (SESSION_LIFETIME sin
 * uso) o el token cambió porque en otra pestaña se salió del otro lado. En vez de "419 Page Expired",
 * termina de salir y lleva al login. Lo llama App\Exceptions\Handler.
 *
 * Salir sigue protegido: la sesión solo se cierra si el pedido sale de una página de SIEPG
 * (Sec-Fetch-Site: same-origin, que el navegador pone y otra página no puede cambiar). Si no, solo
 * lleva al login, que a quien sigue con sesión lo devuelve a su inicio.
 */
final class SalidaSinToken
{
    /** Ruta de salir => [guard, ruta del login] */
    private const SALIDAS = [
        'tramite.personal.salir' => [AccesoPersonal::GUARD, 'login'],
        'tramite.estudiante.salir' => [AccesoEstudiante::GUARD, 'plataforma.login'],
    ];

    public static function responder(HttpException $e, Request $request): ?RedirectResponse
    {
        $ruta = $request->route()?->getName();
        $salida = $ruta ? (self::SALIDAS[$ruta] ?? null) : null;

        if (! $salida || ! $e->getPrevious() instanceof TokenMismatchException) {
            return null;
        }

        [$guard, $login] = $salida;

        if ($request->headers->get('Sec-Fetch-Site') === 'same-origin') {
            Auth::guard($guard)->logout();
            $request->session()->regenerateToken();
        }

        return redirect()->route($login);
    }
}
