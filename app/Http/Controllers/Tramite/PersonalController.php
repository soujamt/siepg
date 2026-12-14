<?php

namespace App\Http\Controllers\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Http\Controllers\Controller;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Movimiento;
use App\Models\Tramite\Tipo;
use App\Models\Usuario;
use App\Services\Tramite\AreasDelUsuario;
use App\Services\Tramite\Colas;
use App\Services\Tramite\Texto;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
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
     * Páginas desde las que se abre un expediente: sección => [título, descripción, habilidad que da acceso].
     * Inicio y Expedientes los ve todo el personal del módulo (la ruta de Expedientes ya pide viewAny).
     */
    public const SECCIONES = [
        'inicio' => ['Inicio', 'Lo que espera un paso tuyo, lo que lleva más tiempo y lo último que pasó.', null],
        'recepcion' => ['Bandeja de Secretaría', 'Recibe las solicitudes, genera las constancias y registra su firma y entrega.', 'tramite.recepcion'],
        'evaluacion' => ['Por atender', 'Los expedientes en tu etapa de la ruta: revísalos y, en Coordinación, haz el informe para Dirección.', 'tramite.evaluacion'],
        'expedientes' => ['Expedientes', 'Todos los expedientes que puedes ver, con su estado y quién los tiene ahora.', null],
        'constancias' => ['Constancias emitidas', 'Libro de constancias por año: en firma, por entregar, entregadas y anuladas.', 'tramite.reportes'],
    ];

    /** Cuántos muestra el inicio en "Llevan más tiempo esperando" y en "Actividad reciente". */
    private const EN_INICIO = ['esperando' => 5, 'actividad' => 8];

    /**
     * Inicio del personal: una tarjeta por cada cola de trabajo del usuario (App\Services\Tramite\Colas), con el
     * más antiguo de cada una; los expedientes que llevan más tiempo en su paso y lo último que pasó en los que ve.
     * Sin colas (Administración), las tarjetas resumen los expedientes en trámite, entregados y anulados.
     */
    public function inicio(Colas $colas): View
    {
        /** @var Usuario $usuario */
        $usuario = Auth::guard(AccesoPersonal::GUARD)->user();
        $visibles = fn () => Expediente::query()->visiblesPara($usuario);
        $claves = $colas->del($usuario);

        // [texto, ícono, filtro, url, tono, qué son, pie: "antiguo" (cuánto espera el más antiguo) o un texto fijo]
        $tarjetas = $claves !== []
            ? array_merge(
                array_map(fn (string $clave) => [
                    Colas::COLAS[$clave][0],
                    Colas::COLAS[$clave][1],
                    $colas->filtro($clave, $usuario),
                    route('tramite.personal.'.Colas::COLAS[$clave][2], ['pestana' => $clave]),
                    Colas::COLAS[$clave][3],
                    Colas::COLAS[$clave][4],
                    'antiguo',
                ], $claves),
                // Lo que devolvió su área al estudiante: no espera un paso suyo, pero lo sigue
                array_map(fn (string $clave) => [
                    Colas::SEGUIMIENTO[$clave][0],
                    Colas::SEGUIMIENTO[$clave][1],
                    $colas->filtroSeguimiento($clave, $usuario),
                    route('tramite.personal.evaluacion', ['pestana' => $clave]),
                    Colas::SEGUIMIENTO[$clave][2],
                    Colas::SEGUIMIENTO[$clave][3],
                    'Los tiene el estudiante',
                ], $colas->seguimientoDe($usuario)),
            )
            : [
                ['En trámite', 'folder-open', fn (Builder $q) => $q->abiertos(), route('tramite.personal.expedientes'),
                    'tono-azul', 'Siguen en la ruta', 'antiguo'],
                ['Entregados', 'badge-check', fn (Builder $q) => $q->enEstado(EstadoExpediente::Entregado),
                    route('tramite.personal.expedientes', ['pestana' => 'entregados']), 'tono-verde', 'Ya terminaron', null],
                ['Anulados', 'minus-circle', fn (Builder $q) => $q->enEstado(EstadoExpediente::Anulado),
                    route('tramite.personal.expedientes', ['pestana' => 'anulados']), 'tono-gris', 'No continuaron', null],
            ];

        $tarjetas = array_map(fn (array $t) => [
            'texto' => $t[0],
            'icono' => $t[1],
            'url' => $t[3],
            'tono' => $t[4],
            'descripcion' => $t[5],
            'pie' => $t[6],
            'cantidad' => $visibles()->tap($t[2])->count(),
            'antiguo' => $t[6] === 'antiguo' ? $visibles()->tap($t[2])->conEspera()->orderBy('espera_desde')->first()?->espera() : null,
        ], $tarjetas);

        $esperando = $visibles()
            ->tap($claves !== [] ? $colas->todas($usuario) : fn (Builder $q) => $q->abiertos())
            ->conEspera()
            ->with(['tipo', 'persona', 'evaluaciones.area'])
            ->orderBy('espera_desde')
            ->limit(self::EN_INICIO['esperando'])
            ->get();

        $actividad = Movimiento::query()
            ->whereHas('expediente', fn (Builder $q) => $q->visiblesPara($usuario))
            ->with('expediente')
            ->orderByDesc('id_tramite_movimiento')
            ->limit(self::EN_INICIO['actividad'])
            ->get();

        $areas = app(AreasDelUsuario::class)->de($usuario);

        return view('tramite.personal.inicio', [
            // "Inicio de Secretaría Académica" si es de una sola área
            'area' => $areas->count() === 1 ? $areas->first()->nombre : null,
            // Solo el primer nombre: "Hola, Sara"
            'saludo' => Texto::titulo(strtok((string) $usuario->trabajador_tipo_trabajador?->trabajador?->trabajador_nombre, ' ') ?: ''),
            'tarjetas' => $tarjetas,
            'conColas' => $claves !== [],
            'esperando' => $esperando,
            'actividad' => $actividad,
        ]);
    }

    public function recepcion(): View
    {
        return $this->bandeja('recepcion');
    }

    public function evaluacion(): View
    {
        return $this->bandeja('evaluacion');
    }

    public function expedientes(): View
    {
        return $this->bandeja('expedientes');
    }

    public function constancias(): View
    {
        [$titulo, $descripcion] = self::SECCIONES['constancias'];

        return view('tramite.personal.constancias', ['titulo' => $titulo, 'descripcion' => $descripcion]);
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
        $habilidad = self::SECCIONES[$desde][2];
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

    private function bandeja(string $seccion): View
    {
        [$titulo, $descripcion] = self::SECCIONES[$seccion];

        return view('tramite.personal.bandeja', ['seccion' => $seccion, 'titulo' => $titulo, 'descripcion' => $descripcion]);
    }
}
