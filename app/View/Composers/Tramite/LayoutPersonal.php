<?php

namespace App\View\Composers\Tramite;

use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Area;
use App\Models\Usuario;
use App\Services\Tramite\Actor;
use App\Services\Tramite\AreasDelUsuario;
use App\Services\Tramite\Colas;
use App\Services\Tramite\Texto;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Datos del layout del personal: nombre y áreas del usuario, pendientes de cada bandeja para el menú
 * y el enlace de vuelta a su módulo de SIEPG. Las vistas de muestra (sin sesión) definen los suyos.
 */
class LayoutPersonal
{
    public function __construct(
        private readonly AreasDelUsuario $areas,
        private readonly Colas $colas,
    ) {
    }

    public function compose(View $view): void
    {
        $usuario = Auth::guard(AccesoPersonal::GUARD)->user();

        if (! $usuario instanceof Usuario || array_key_exists('tramiteUsuario', $view->getData())) {
            return;
        }

        // Cada bandeja del menú suma sus colas de trabajo
        $pendientes = ['recepcion' => 0, 'evaluacion' => 0];
        foreach ($this->colas->contar($usuario) as $clave => $cantidad) {
            $pendientes[Colas::COLAS[$clave][2]] += $cantidad;
        }

        $view->with([
            'tramiteUsuario' => [
                'nombre' => Texto::titulo(Actor::personal($usuario)->nombre),
                'corto' => Texto::titulo($usuario->trabajador_tipo_trabajador?->trabajador?->primeros_nombres),
                'correo' => $usuario->usuario_correo,
                'etiquetas' => $this->areas->de($usuario)->pluck('nombre')->all(),
                'salir' => route('tramite.personal.salir'),
            ],
            'tramitePendientes' => $pendientes,
            'tramiteNotificaciones' => array_sum($pendientes),
            'tramiteInicioSiepg' => $this->inicioEnSiepg($usuario),
        ]);
    }

    /** Pantalla de inicio del usuario en SIEPG, según las mismas reglas del login. Secretaría no tiene. */
    private function inicioEnSiepg(Usuario $usuario): ?string
    {
        $ruta = match (Area::areaSiepgDe($usuario)) {
            3 => 'administrador.dashboard',
            1 => 'contable.inicio',
            9 => 'record.inicio',
            default => match ((int) $usuario->trabajador_tipo_trabajador?->id_tipo_trabajador) {
                2 => 'coordinador.inicio',
                1 => 'docente.inicio',
                default => null,
            },
        };

        return $ruta ? route($ruta) : null;
    }
}
