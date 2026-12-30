<?php

namespace App\View\Composers\Tramite;

use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Area;
use App\Models\Usuario;
use App\Services\Tramite\Actor;
use App\Services\Tramite\AreasDelUsuario;
use App\Services\Tramite\Colas;
use App\Services\Tramite\Pendientes;
use App\Services\Tramite\Texto;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Datos del layout del personal: su nombre y sus áreas, las bandejas del menú con sus colas, lo de la campanita y el enlace
 * de vuelta a su módulo de SIEPG. Las vistas de muestra (sin sesión) definen los suyos.
 */
class LayoutPersonal
{
    public function __construct(
        private readonly AreasDelUsuario $areas,
        private readonly Colas $colas,
        private readonly Pendientes $pendientes,
    ) {
    }

    public function compose(View $view): void
    {
        $usuario = Auth::guard(AccesoPersonal::GUARD)->user();

        if (! $usuario instanceof Usuario || array_key_exists('tramiteUsuario', $view->getData())) {
            return;
        }

        $menu = $this->colas->menu($usuario);

        $view->with([
            'tramiteUsuario' => [
                'nombre' => Texto::titulo(Actor::personal($usuario)->nombre),
                'corto' => Texto::titulo($usuario->trabajador_tipo_trabajador?->trabajador?->primeros_nombres),
                'detalle' => Texto::enumerar($this->areas->de($usuario)->pluck('nombre')->all()),
                'salir' => route('tramite.personal.salir'),
            ],
            'tramiteMenu' => $menu,
            'tramiteAvisos' => $this->pendientes->avisosDelPersonal($usuario, $menu),
            'tramiteInicioSiepg' => self::inicioEnSiepg($usuario),
            'tramiteVentanilla' => route('tramite.personal.ventanilla'),
        ]);
    }

    /** Pantalla de inicio del usuario en SIEPG, según las mismas reglas del login. Secretaría no tiene. */
    public static function inicioEnSiepg(Usuario $usuario): ?string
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
