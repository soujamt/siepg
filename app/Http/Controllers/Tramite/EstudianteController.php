<?php

namespace App\Http\Controllers\Tramite;

use App\Http\Controllers\Controller;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Models\Tramite\Expediente;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Páginas del estudiante. Cada página es un layout con un componente Livewire (app/Http/Livewire/Tramite/Estudiante).
 */
class EstudianteController extends Controller
{
    public function inicio(Request $request): View
    {
        $expedientes = Expediente::delEstudiante((int) $request->user()->id_persona)
            ->with('tipo', 'constancia')
            ->orderByDesc('id_tramite_expediente')
            ->get();

        return view('tramite.estudiante.inicio', ['expedientes' => $expedientes]);
    }

    public function nueva(): View
    {
        return view('tramite.estudiante.nueva');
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
