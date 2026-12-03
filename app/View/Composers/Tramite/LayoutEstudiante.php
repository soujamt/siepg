<?php

namespace App\View\Composers\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Models\Tramite\Expediente;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\Actor;
use App\Services\Tramite\Texto;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Datos del layout del estudiante: su nombre y cuántos expedientes esperan algo de él
 * (corregir una observación o recoger la constancia). Las vistas de muestra definen los suyos.
 */
class LayoutEstudiante
{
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
                'correo' => $estudiante->usuario_estudiante,
                'etiquetas' => ['Estudiante'],
                'salir' => route('tramite.estudiante.salir'),
            ],
            'tramiteNotificaciones' => Expediente::delEstudiante((int) $estudiante->id_persona)
                ->enEstado([EstadoExpediente::Observado, EstadoExpediente::Listo])
                ->count(),
        ]);
    }
}
