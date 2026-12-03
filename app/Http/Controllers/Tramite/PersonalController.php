<?php

namespace App\Http\Controllers\Tramite;

use App\Http\Controllers\Controller;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Expediente;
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
     * Listados desde los que se abre un expediente: sección => [título, descripción, habilidad que da acceso].
     * Expedientes lo ve todo el personal del módulo (la ruta ya pide viewAny).
     */
    public const SECCIONES = [
        'recepcion' => ['Bandeja de Secretaría', 'Recibe las solicitudes, genera las constancias y registra su firma y entrega.', 'tramite.recepcion'],
        'evaluacion' => ['Por evaluar', 'Expedientes derivados a tu área: da tu conformidad u observa para que el estudiante corrija.', 'tramite.evaluacion'],
        'expedientes' => ['Expedientes', 'Todos los expedientes que puedes ver, con su estado y quién los tiene ahora.', null],
        'constancias' => ['Constancias emitidas', 'Libro de constancias por año: en firma, por entregar, entregadas y anuladas.', 'tramite.reportes'],
    ];

    /** Lleva a la primera bandeja que le toca al usuario. */
    public function inicio(): RedirectResponse
    {
        $ruta = match (true) {
            Gate::allows('tramite.recepcion') => 'tramite.personal.recepcion',
            Gate::allows('tramite.evaluacion') => 'tramite.personal.evaluacion',
            default => 'tramite.personal.expedientes',
        };

        return redirect()->route($ruta);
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

    public function areas(): View
    {
        return view('tramite.personal.areas');
    }

    /**
     * ?desde= indica el listado de origen, para marcar el menú y volver a él con sus filtros
     * (la URL anterior, si es la de ese listado). Si el usuario no tiene ese listado, vuelve a Expedientes.
     */
    public function expediente(Request $request, Expediente $expediente): View
    {
        $desde = (string) $request->query('desde');
        $habilidad = self::SECCIONES[$desde][2] ?? 'no-existe';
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
