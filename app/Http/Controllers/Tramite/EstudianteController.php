<?php

namespace App\Http\Controllers\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Http\Controllers\Controller;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Services\Tramite\Paginacion;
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
        $propios = fn () => Expediente::delEstudiante((int) $request->user()->id_persona);

        $expedientes = $propios()
            ->with('tipo', 'constancia')
            ->orderByDesc('id_tramite_expediente')
            ->paginate(Paginacion::valida($request->query('por_pagina')))
            ->withQueryString();

        // Los avisos (corregir, recoger) miran todos sus expedientes, no solo los de la página que se ve
        $avisos = $propios()
            ->enEstado([EstadoExpediente::Observado, EstadoExpediente::Listo])
            ->with('tipo', 'constancia')
            ->orderBy('id_tramite_expediente')
            ->get();

        return view('tramite.estudiante.inicio', [
            'expedientes' => $expedientes,
            'avisos' => $avisos,
            // Sin trámites, la página explica los pasos y muestra lo que puede pedir
            'disponibles' => $expedientes->total() === 0 ? Tipo::query()->disponibles()->with('conceptoPago')->get() : collect(),
        ]);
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
