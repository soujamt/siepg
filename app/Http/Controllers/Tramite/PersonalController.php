<?php

namespace App\Http\Controllers\Tramite;

use App\Http\Controllers\Controller;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Models\Usuario;
use App\Services\Tramite\Colas;
use App\Services\Tramite\Inicio;
use App\Services\Tramite\Preparacion;
use App\Services\Tramite\Texto;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Páginas del personal. Cada página es un layout con un componente Livewire (app/Http/Livewire/Tramite/Personal);
 * los permisos están en las rutas (->can) y se repiten en los componentes.
 */
class PersonalController extends Controller
{
    /**
     * Páginas desde las que se abre un expediente: sección => [título, habilidad que da acceso].
     * Inicio y Expedientes los ve todo el personal del módulo (la ruta de Expedientes ya pide viewAny).
     */
    public const SECCIONES = [
        'inicio' => ['Inicio', null],
        'recepcion' => ['Bandeja de Secretaría', 'tramite.recepcion'],
        'evaluacion' => ['Por atender', 'tramite.evaluacion'],
        'expedientes' => ['Expedientes', null],
        'constancias' => ['Constancias emitidas', 'tramite.reportes'],
    ];

    /**
     * Una oficina ve la ruta desde su lugar y por dónde empezar; Administración, que no atiende expedientes, los ve todos. Antes de la
     * primera solicitud, a Administración le dice qué falta para abrir el trámite.
     */
    public function inicio(Inicio $inicio, Preparacion $preparacion, Colas $colas): View
    {
        /** @var Usuario $usuario */
        $usuario = Auth::guard(AccesoPersonal::GUARD)->user();
        // Solo el primer nombre: "Hola, Sara"
        $nombre = Texto::titulo(strtok((string) $usuario->trabajador_tipo_trabajador?->trabajador?->trabajador_nombre, ' ') ?: '');
        $saludo = $nombre !== '' ? "Hola, {$nombre}" : 'Hola';

        if ($colas->del($usuario) !== []) {
            return view('tramite.personal.inicio', ['saludo' => $saludo] + $inicio->deUnaOficina($usuario));
        }

        $falta = $preparacion->pendiente();

        return $falta !== null
            ? view('tramite.personal.inicio-preparacion', ['saludo' => $saludo] + $falta)
            : view('tramite.personal.inicio-administracion', ['saludo' => $saludo] + $inicio->deAdministracion($usuario));
    }

    public function recepcion(Request $request, Colas $colas): View
    {
        return $this->bandeja($request, $colas, 'recepcion');
    }

    public function evaluacion(Request $request, Colas $colas): View
    {
        return $this->bandeja($request, $colas, 'evaluacion');
    }

    public function expedientes(): View
    {
        return view('tramite.personal.bandeja', ['seccion' => 'expedientes', 'titulo' => self::SECCIONES['expedientes'][0]]);
    }

    public function constancias(): View
    {
        return view('tramite.personal.constancias', ['titulo' => self::SECCIONES['constancias'][0]]);
    }

    public function reportes(): View
    {
        return view('tramite.personal.reportes');
    }

    public function tipos(): View
    {
        return view('tramite.personal.tipos');
    }

    public function nuevoTipo(): View
    {
        return view('tramite.personal.editar-tipo', ['tipo' => null]);
    }

    public function editarTipo(Tipo $tipo): View
    {
        return view('tramite.personal.editar-tipo', ['tipo' => $tipo]);
    }

    public function areas(): View
    {
        return view('tramite.personal.areas');
    }

    public function agregarPersona(): View
    {
        return view('tramite.personal.agregar-persona');
    }

    /** Solo las áreas que evalúan tienen responsable, y por eso firma. */
    public function firma(Area $area): View
    {
        abort_unless($area->activo && $area->puedeTenerResponsable(), 404);

        return view('tramite.personal.firma', ['area' => $area]);
    }

    /**
     * ?desde= indica el listado de origen, para marcar el menú y volver a él con sus filtros
     * (la URL anterior, si es la de ese listado). Si el usuario no tiene ese listado, vuelve a Expedientes.
     */
    public function expediente(Request $request, Expediente $expediente): View
    {
        $desde = (string) $request->query('desde');
        $desde = array_key_exists($desde, self::SECCIONES) ? $desde : 'expedientes';
        $habilidad = self::SECCIONES[$desde][1];
        $desde = $habilidad === null || Gate::allows($habilidad) ? $desde : 'expedientes';

        $listado = route("tramite.personal.{$desde}");
        $anterior = (string) $request->headers->get('referer');

        return view('tramite.personal.expediente', [
            'expediente' => $expediente,
            'desde' => $desde,
            'tituloBandeja' => self::SECCIONES[$desde][0],
            'volver' => strtok($anterior, '?') === $listado ? $anterior : $listado,
        ]);
    }

    /** Cierra solo la sesión de SIEPG: si en el navegador también hay una de la plataforma, sigue abierta. */
    public function salir(Request $request): RedirectResponse
    {
        Auth::guard(AccesoPersonal::GUARD)->logout();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /** El menú marca la pestaña que se abre: la de la dirección o, sin ella, la que toca (como Bandeja::mount). */
    private function bandeja(Request $request, Colas $colas, string $seccion): View
    {
        return view('tramite.personal.bandeja', [
            'seccion' => $seccion,
            'titulo' => self::SECCIONES[$seccion][0],
            'menuCola' => $request->query('pestana') ?: $colas->alEntrar(Auth::guard(AccesoPersonal::GUARD)->user(), $seccion),
        ]);
    }
}
