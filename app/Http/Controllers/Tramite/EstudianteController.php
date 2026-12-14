<?php

namespace App\Http\Controllers\Tramite;

use App\Http\Controllers\Controller;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Services\Tramite\Paginacion;
use App\Services\Tramite\Texto;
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
        $idPersona = (int) $request->user()->id_persona;

        $expedientes = Expediente::delEstudiante($idPersona)
            ->with('tipo', 'constancia', 'evaluaciones.area')
            ->orderByDesc('id_tramite_expediente')
            ->paginate(Paginacion::valida($request->query('por_pagina')))
            ->withQueryString();

        // Los avisos (corregir, pagar, recoger) miran todos sus expedientes, no solo los de la página que se ve
        $avisos = Expediente::esperanAlEstudiante($idPersona)
            ->with('tipo', 'constancia', 'evaluaciones.area')
            ->orderBy('id_tramite_expediente')
            ->get();

        return view('tramite.estudiante.inicio', [
            'expedientes' => $expedientes,
            'avisos' => $avisos,
            'disponibles' => Tipo::query()->disponibles()->with('conceptoPago', 'requisitos')->get(),
            'saludo' => Texto::titulo($request->user()->persona?->primeros_nombres),
        ]);
    }

    /** ?tipo= llega desde las constancias de Mis trámites: el asistente empieza con esa elegida. */
    public function nueva(Request $request): View
    {
        return view('tramite.estudiante.nueva', ['tipo' => $request->integer('tipo') ?: null]);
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
