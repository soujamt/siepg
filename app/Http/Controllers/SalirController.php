<?php

namespace App\Http\Controllers;

use App\Services\Acceso\Salida;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "Cerrar sesión" del personal, la plataforma y la evaluación (rutas en Salida::RUTAS).
 *
 * Solo cierra la sesión de ese lado, porque todos comparten la sesión del navegador, y no cambia el
 * token, para no dejar vencidas las páginas que siguen abiertas del otro lado (como antes, cuando era una
 * acción de Livewire).
 */
class SalirController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        [$guard, $login] = Salida::RUTAS[$request->route()->getName()];

        Auth::guard($guard)->logout();

        return redirect()->route($login);
    }
}
