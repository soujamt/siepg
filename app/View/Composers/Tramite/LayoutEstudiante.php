<?php

namespace App\View\Composers\Tramite;

use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\Actor;
use App\Services\Tramite\Estudios;
use App\Services\Tramite\Pendientes;
use App\Services\Tramite\Texto;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Datos del layout del estudiante: su nombre, su programa y los trámites que esperan algo de él (corregir una
 * observación, pagar un saldo o recoger la constancia). Las vistas de muestra definen los suyos.
 */
class LayoutEstudiante
{
    public function __construct(private readonly Pendientes $pendientes)
    {
    }

    public function compose(View $view): void
    {
        $estudiante = Auth::guard(AccesoEstudiante::GUARD)->user();

        if (! $estudiante instanceof UsuarioEstudiante || array_key_exists('tramiteUsuario', $view->getData())) {
            return;
        }

        $view->with([
            'tramiteUsuario' => [
                'nombre' => Texto::titulo(Actor::estudiante($estudiante)->nombre),
                'corto' => Texto::titulo($estudiante->persona?->primeros_nombres),
                'detalle' => $this->programa($estudiante),
                'salir' => route('tramite.estudiante.salir'),
            ],
            'tramiteAvisos' => $this->pendientes->avisosDelEstudiante($estudiante),
        ]);
    }

    /** El programa que lleva ahora o el último que llevó; «Postulante» si todavía no ingresó a ninguno. */
    private function programa(UsuarioEstudiante $estudiante): string
    {
        return Estudios::dePersona((int) $estudiante->id_persona)->first()?->nombre() ?? 'Postulante';
    }
}
