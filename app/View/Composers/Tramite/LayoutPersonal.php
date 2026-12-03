<?php

namespace App\View\Composers\Tramite;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use App\Services\Tramite\Actor;
use App\Services\Tramite\AreasDelUsuario;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Datos del layout del personal: nombre y áreas del usuario, pendientes de cada bandeja para el menú
 * y el enlace de vuelta a su módulo de SIEPG. Las vistas de muestra (sin sesión) definen los suyos.
 */
class LayoutPersonal
{
    public function __construct(private readonly AreasDelUsuario $areas)
    {
    }

    public function compose(View $view): void
    {
        $usuario = Auth::guard(AccesoPersonal::GUARD)->user();

        if (! $usuario instanceof Usuario || array_key_exists('tramiteUsuario', $view->getData())) {
            return;
        }

        $pendientes = [
            'recepcion' => Gate::forUser($usuario)->allows('tramite.recepcion')
                ? Expediente::enEstado([EstadoExpediente::Registrado, EstadoExpediente::PorEmitir, EstadoExpediente::Emitido, EstadoExpediente::Listo])->count()
                : 0,
            'evaluacion' => $this->porEvaluar($usuario),
        ];

        $view->with([
            'tramiteUsuario' => [
                'nombre' => self::titulo(Actor::personal($usuario)->nombre),
                'corto' => self::titulo($usuario->trabajador_tipo_trabajador?->trabajador?->primeros_nombres),
                'correo' => $usuario->usuario_correo,
                'etiquetas' => $this->areas->de($usuario)->pluck('nombre')->all(),
                'salir' => route('tramite.personal.salir'),
            ],
            'tramitePendientes' => $pendientes,
            'tramiteNotificaciones' => array_sum($pendientes),
            'tramiteInicioSiepg' => $this->inicioEnSiepg($usuario),
        ]);
    }

    /** "JAMT MENDOZA" → "Jamt Mendoza". Vacío si no hay nombre, para que el layout use el completo. */
    public static function titulo(?string $texto): string
    {
        return mb_convert_case(mb_strtolower(trim((string) $texto)), MB_CASE_TITLE);
    }

    private function porEvaluar(Usuario $usuario): int
    {
        $evaluadoras = $this->areas->evaluadoras($usuario);

        if ($evaluadoras === []) {
            return 0;
        }

        return Expediente::query()
            ->enEstado([EstadoExpediente::EnEvaluacion, EstadoExpediente::Observado])
            ->whereHas('evaluaciones', fn ($q) => $q->whereIn('id_tramite_area', $evaluadoras)->where('estado', EstadoEvaluacion::Pendiente->value))
            ->count();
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
