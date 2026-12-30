<?php

namespace App\Http\Controllers\Tramite;

use App\Http\Controllers\Controller;
use App\Services\Tramite\RegistroDeCuenta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** El registro corto y la contraseña olvidada: las páginas a las que se llega desde el ingreso de la Plataforma del Estudiante, sin sesión. */
class CuentaController extends Controller
{
    public function nueva(): View
    {
        return view('tramite.cuenta.nueva');
    }

    /** Solo si acaba de registrarse o quiso ingresar sin confirmar su correo. */
    public function confirmar(): View|RedirectResponse
    {
        return RegistroDeCuenta::enCurso() ? view('tramite.cuenta.confirmar') : redirect()->route('tramite.cuenta.nueva');
    }

    public function olvide(): View
    {
        return view('tramite.cuenta.olvide');
    }

    public function clave(string $token): View
    {
        return view('tramite.cuenta.clave', ['token' => $token]);
    }
}
