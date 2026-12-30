<?php

namespace App\Http\Controllers\Tramite;

use App\Http\Controllers\Controller;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Models\Tramite\Expediente;
use App\Services\Tramite\EnLaPlataforma;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Páginas del estudiante. Cada página es un layout con un componente Livewire (app/Http/Livewire/Tramite/Estudiante).
 */
class EstudianteController extends Controller
{
    public function inicio(): View
    {
        return view('tramite.estudiante.inicio');
    }

    /** ?tipo= llega desde las constancias de Mis trámites: el asistente empieza con esa elegida. ?programa=otro, para agregar el que llevó antes. */
    public function nueva(Request $request): View
    {
        if ($agrega = $request->query('programa') === 'otro') {
            $request->session()->put(EnLaPlataforma::AGREGA, true);
        }

        return view('tramite.estudiante.nueva', ['tipo' => $request->integer('tipo') ?: null, 'agrega' => $agrega]);
    }

    public function expediente(Expediente $expediente): View
    {
        return view('tramite.estudiante.expediente', ['expediente' => $expediente]);
    }

    /** Cierra solo la sesión de la plataforma. */
    public function salir(Request $request): RedirectResponse
    {
        Auth::guard(AccesoEstudiante::GUARD)->logout();
        $request->session()->regenerateToken();

        return redirect()->route('plataforma.login');
    }
}
