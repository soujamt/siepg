<?php

namespace App\Exceptions\Tramite;

use App\Http\Middleware\Tramite\AccesoEstudiante;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Area;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\AreasDelUsuario;
use App\Services\Tramite\Colas;
use App\Services\Tramite\Equipo;
use App\Services\Tramite\Texto;
use App\View\Composers\Tramite\LayoutPersonal;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Lo que se ve en el módulo cuando una página no existe (404) o no es para quien la abre (403): en vez de la página de error de
 * Laravel, dice qué pasó y a dónde ir. TramiteServiceProvider la registra en el manejador de errores; de las demás páginas de SIEPG,
 * de las respuestas JSON y de las peticiones de Livewire no se ocupa.
 */
final class PaginasDeError
{
    public function __construct(private readonly AreasDelUsuario $areas, private readonly Colas $colas)
    {
    }

    public function __invoke(HttpExceptionInterface $e, Request $request): ?Response
    {
        $codigo = $e->getStatusCode();
        $ruta = $request->route();

        if (! in_array($codigo, [403, 404], true) || ! $ruta || $request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return null;
        }

        if ($ruta->named('tramite.personal.*') && ($usuario = Auth::guard(AccesoPersonal::GUARD)->user()) instanceof Usuario) {
            return $this->areas->de($usuario)->isEmpty()
                ? response()->view('tramite.fuera', $this->sinArea($usuario), $codigo)
                : response()->view('tramite.error', ['layout' => 'tramite.layouts.personal'] + $this->delPersonal($usuario, $codigo, $ruta->named('tramite.personal.expediente')), $codigo);
        }

        if ($ruta->named('tramite.estudiante.*') && Auth::guard(AccesoEstudiante::GUARD)->user() instanceof UsuarioEstudiante) {
            return response()->view('tramite.error', ['layout' => 'tramite.layouts.estudiante'] + $this->delEstudiante($ruta->named('tramite.estudiante.expediente')), $codigo);
        }

        return null;
    }

    /** Ingresó bien a SIEPG, pero nadie lo agregó todavía a un área: a quién pedírselo. */
    private function sinArea(Usuario $usuario): array
    {
        return [
            'nombre' => Texto::titulo(strtok((string) $usuario->trabajador_tipo_trabajador?->trabajador?->trabajador_nombre, ' ') ?: ''),
            // Con dos basta: si administran más, sobra nombrarlos a todos
            'administran' => Equipo::activos(Area::ADMINISTRACION)->take(2)->pluck('nombre')->all(),
            'inicioSiepg' => LayoutPersonal::inicioEnSiepg($usuario),
        ];
    }

    private function delPersonal(Usuario $usuario, int $codigo, bool $expediente): array
    {
        $areas = $this->areas->de($usuario);
        $colas = $this->colas->del($usuario);
        $inicio = ['Ir al inicio', 'home', route('tramite.personal.inicio')];
        $bandeja = $colas === []
            ? ['Volver a Expedientes', 'arrow-left', route('tramite.personal.expedientes')]
            : ['Volver a la bandeja', 'arrow-left', route('tramite.personal.'.Colas::COLAS[$colas[0]][2])];

        return match (true) {
            $codigo === 403 => [
                'titulo' => 'Esta página es de otra oficina',
                'miga' => 'Sin acceso',
                'icono' => 'lock',
                'mensaje' => 'No puedes entrar con tu usuario',
                'texto' => 'Tu usuario es de '.Texto::enumerar($this->oficinas($areas)).'. Si necesitas esta página, pídesela a quien administra el módulo.',
                'botones' => [$inicio],
            ],
            // A propósito no dice cuál de los dos casos es
            $expediente => [
                'titulo' => 'No encontramos ese expediente',
                'miga' => 'No encontrado',
                'migas' => ['Expedientes' => route('tramite.personal.expedientes')],
                'menuActivo' => 'expedientes',
                'icono' => 'folder-off',
                'mensaje' => 'Aquí no hay ningún expediente',
                'texto' => 'La dirección puede estar mal escrita'
                    .($areas->has(Area::SECRETARIA) || $areas->has(Area::ADMINISTRACION) ? '' : ', o el expediente todavía no llega a '.Texto::enumerar($this->oficinas($areas), 'o'))
                    .'. Búscalo por nombre, DNI o código.',
                'ventanilla' => true,
                'botones' => [$bandeja],
            ],
            default => self::nadaAqui([$inicio]),
        };
    }

    private function delEstudiante(bool $expediente): array
    {
        $inicio = ['Ir a Mis trámites', 'arrow-left', route('tramite.estudiante.inicio')];

        return $expediente
            ? [
                'titulo' => 'No encontramos esa solicitud',
                'miga' => 'No encontrada',
                'icono' => 'folder-off',
                'mensaje' => 'Aquí no hay ninguna solicitud tuya',
                'texto' => 'La dirección puede estar mal escrita. Todas las que pediste están en «Mis trámites».',
                'botones' => [$inicio],
            ]
            : self::nadaAqui([$inicio]);
    }

    private static function nadaAqui(array $botones): array
    {
        return [
            'titulo' => 'No encontramos esa página',
            'miga' => 'No encontrada',
            'icono' => 'file-off',
            'mensaje' => 'Aquí no hay nada',
            'texto' => 'La dirección puede estar mal escrita, o lo que buscas ya no existe.',
            'botones' => $botones,
        ];
    }

    /** @return list<string> */
    private function oficinas(Collection $areas): array
    {
        return $areas->map(fn (Area $area) => $area->oficina())->values()->all();
    }
}
