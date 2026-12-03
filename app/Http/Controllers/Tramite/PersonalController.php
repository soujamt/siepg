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
    /** Sección => [título, descripción] de cada bandeja. */
    public const BANDEJAS = [
        'recepcion' => ['Bandeja de Secretaría', 'Recibe las solicitudes, genera las constancias y registra su firma y entrega.'],
        'evaluacion' => ['Por evaluar', 'Expedientes derivados a tu área: da tu conformidad u observa para que el estudiante corrija.'],
        'expedientes' => ['Expedientes', 'Todos los expedientes que puedes ver, con su estado y quién los tiene ahora.'],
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

    /**
     * ?desde= indica la bandeja de origen, para marcar el menú y volver a ella con sus filtros.
     * Si el usuario no tiene esa bandeja, vuelve a Expedientes.
     */
    public function expediente(Request $request, Expediente $expediente): View
    {
        $desde = (string) $request->query('desde');
        $desde = in_array($desde, ['recepcion', 'evaluacion'], true) && Gate::allows("tramite.{$desde}") ? $desde : 'expedientes';

        $bandeja = route("tramite.personal.{$desde}");
        $anterior = (string) $request->headers->get('referer');

        return view('tramite.personal.expediente', [
            'expediente' => $expediente,
            'desde' => $desde,
            'tituloBandeja' => self::BANDEJAS[$desde][0],
            'volver' => str_starts_with($anterior, $bandeja) ? $anterior : $bandeja,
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
        [$titulo, $descripcion] = self::BANDEJAS[$seccion];

        return view('tramite.personal.bandeja', ['seccion' => $seccion, 'titulo' => $titulo, 'descripcion' => $descripcion]);
    }
}
