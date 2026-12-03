<?php

namespace App\Services\Acceso;

use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Http\Middleware\Tramite\AccesoPersonal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Las salidas de SIEPG: cada "Cerrar sesión" / "Salir" es un formulario POST a una de estas rutas.
 *
 * Si el token del formulario ya no sirve (la sesión venció por SESSION_LIFETIME sin uso, o el token cambió
 * porque en otra pestaña se salió del trámite), en vez de "419 Page Expired" termina de salir y lleva al login
 * (sinToken, que llama App\Exceptions\Handler).
 *
 * Salir sigue protegido: con el token vencido la sesión solo se cierra si el pedido sale de una página de
 * SIEPG (Sec-Fetch-Site: same-origin, que el navegador pone y otra página no puede cambiar). Si no, solo
 * lleva al login, que a quien sigue con sesión lo devuelve a su inicio.
 */
final class Salida
{
    /** Ruta de salir => [guard, ruta del login] */
    public const RUTAS = [
        'salir' => ['usuario', 'login'],
        'plataforma.salir' => ['plataforma', 'plataforma.login'],
        'evaluacion.salir' => ['evaluacion', 'evaluacion.login'],
        'tramite.personal.salir' => [AccesoPersonal::GUARD, 'login'],
        'tramite.estudiante.salir' => [AccesoEstudiante::GUARD, 'plataforma.login'],
    ];

    public static function sinToken(HttpException $e, Request $request): ?RedirectResponse
    {
        $salida = self::RUTAS[$request->route()?->getName() ?? ''] ?? null;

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
