<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Http\Livewire\Tramite\ConPaginacion;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Models\Usuario;
use App\Services\Tramite\AreasDelUsuario;
use App\Services\Tramite\Paginacion;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

/**
 * Bandeja del personal: pestañas con contador, buscador y filtro por constancia. Sirve a las tres secciones:
 *
 *   recepcion    Secretaría: lo que espera un paso suyo (recibir, emitir, firma, entrega) y lo que está en evaluación
 *   evaluacion   Coordinación y Contabilidad: lo que su área debe evaluar y lo que ya evaluó
 *   expedientes  todos los que el usuario puede ver
 *
 * Siempre parte de Expediente::visiblesPara, la misma regla de ExpedientePolicy::view.
 */
class Bandeja extends Component
{
    use AuthorizesRequests;
    use ConPaginacion;

    /** Sección => habilidad que da acceso. */
    public const SECCIONES = [
        'recepcion' => 'tramite.recepcion',
        'evaluacion' => 'tramite.evaluacion',
        'expedientes' => 'viewAny',
    ];

    /** Pestañas con expedientes que esperan un paso del usuario. */
    private const COLAS = ['recibir', 'emitir', 'firma', 'entregar', 'pendientes'];

    public string $seccion = 'expedientes';

    public string $pestana = '';

    public string $buscar = '';

    /** id_tramite_tipo elegido, o vacío para todos. Sin tipo de dato: select2 lo envía como texto. */
    public $tipo = '';

    public function mount(string $seccion): void
    {
        abort_unless(array_key_exists($seccion, self::SECCIONES), 404);

        $this->seccion = $seccion;
        $this->autorizar();

        if (! array_key_exists($this->pestana, $this->pestanas())) {
            $this->pestana = $this->primeraConTrabajo() ?? array_key_first($this->pestanas());
        }
    }

    /** Al entrar sin pestaña, abre la primera cola con expedientes que esperan al usuario. */
    private function primeraConTrabajo(): ?string
    {
        foreach (array_intersect_key($this->pestanas(), array_flip(self::COLAS)) as $clave => [, $filtro]) {
            if ($this->consulta()->tap($filtro)->exists()) {
                return $clave;
            }
        }

        return null;
    }

    /** La URL guarda la pestaña y los filtros; la primera pestaña no se escribe. */
    protected function queryString(): array
    {
        return [
            'pestana' => ['except' => array_key_first($this->pestanas())],
            'buscar' => ['except' => ''],
            'tipo' => ['except' => ''],
            'porPagina' => ['except' => Paginacion::POR_DEFECTO, 'as' => 'por_pagina'],
        ];
    }

    public function hydrate(): void
    {
        $this->autorizar();
    }

    public function pestana(string $clave): void
    {
        if (array_key_exists($clave, $this->pestanas())) {
            $this->pestana = $clave;
            $this->resetPage();
        }
    }

    public function updatingBuscar(): void
    {
        $this->resetPage();
    }

    public function updatingTipo(): void
    {
        $this->resetPage();
    }

    public function limpiar(): void
    {
        $this->reset('buscar', 'tipo');
        $this->resetPage();
    }

    public function render()
    {
        $pestanas = $this->pestanas();
        [, $filtro, $orden] = $pestanas[$this->pestana];

        $expedientes = $this->consulta()
            ->tap($filtro)
            ->with(['tipo', 'persona', 'evaluaciones.area', 'admitido.programa_proceso.programa_plan.programa'])
            ->orderBy('created_at', $orden)
            ->orderBy('id_tramite_expediente', $orden)
            ->paginate($this->filasPorPagina());

        return view('tramite.livewire.personal.bandeja', [
            'expedientes' => $expedientes,
            'pestanas' => collect($pestanas)->map(fn (array $p) => [$p[0], $this->consulta()->tap($p[1])->count()])->all(),
            'tipos' => Tipo::query()->orderBy('orden')->orderBy('nombre')->get(['id_tramite_tipo', 'nombre']),
            'vacio' => $this->mensajeVacio(),
            'filtrando' => trim($this->buscar) !== '' || $this->tipo !== '' && $this->tipo !== null,
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function usuario(): Usuario
    {
        return auth()->user();
    }

    private function autorizar(): void
    {
        $habilidad = self::SECCIONES[$this->seccion] ?? abort(404);
        $this->authorize($habilidad, $habilidad === 'viewAny' ? Expediente::class : []);
    }

    /** Expedientes que el usuario puede ver, con el buscador y el filtro aplicados. */
    private function consulta(): Builder
    {
        return Expediente::query()
            ->visiblesPara($this->usuario())
            ->buscar($this->buscar)
            ->when($this->tipo !== '' && $this->tipo !== null, fn (Builder $q) => $q->where('id_tramite_tipo', (int) $this->tipo));
    }

    /**
     * Pestañas de la sección: clave => [texto, filtro, orden]. Las colas van de la más antigua a la más reciente.
     *
     * @return array<string, array{0: string, 1: Closure(Builder): void, 2: 'asc'|'desc'}>
     */
    private function pestanas(): array
    {
        $estado = fn (EstadoExpediente ...$estados) => fn (Builder $q) => $q->enEstado($estados);

        return match ($this->seccion) {
            'recepcion' => [
                'recibir' => ['Por recibir', $estado(EstadoExpediente::Registrado), 'asc'],
                'emitir' => ['Por emitir', $estado(EstadoExpediente::PorEmitir), 'asc'],
                'firma' => ['En firma', $estado(EstadoExpediente::Emitido), 'asc'],
                'entregar' => ['Por entregar', $estado(EstadoExpediente::Listo), 'asc'],
                'evaluacion' => ['En evaluación', $estado(EstadoExpediente::EnEvaluacion, EstadoExpediente::Observado), 'asc'],
            ],
            'evaluacion' => [
                'pendientes' => ['Por evaluar', fn (Builder $q) => $q
                    ->enEstado([EstadoExpediente::EnEvaluacion, EstadoExpediente::Observado])
                    ->tap($this->evaluadosPorMiArea(EstadoEvaluacion::Pendiente)), 'asc'],
                'observados' => ['Observados', $this->evaluadosPorMiArea(EstadoEvaluacion::Observado), 'desc'],
                'conformes' => ['Conformes', $this->evaluadosPorMiArea(EstadoEvaluacion::Conforme), 'desc'],
            ],
            default => [
                'abiertos' => ['En trámite', fn (Builder $q) => $q->abiertos(), 'desc'],
                'entregados' => ['Entregados', $estado(EstadoExpediente::Entregado), 'desc'],
                'anulados' => ['Anulados', $estado(EstadoExpediente::Anulado), 'desc'],
                'todos' => ['Todos', fn (Builder $q) => $q, 'desc'],
            ],
        };
    }

    /** Expedientes cuya evaluación de alguna de las áreas del usuario está en ese estado. */
    private function evaluadosPorMiArea(EstadoEvaluacion $estado): Closure
    {
        $areas = app(AreasDelUsuario::class)->evaluadoras($this->usuario());

        return fn (Builder $q) => $q->whereHas('evaluaciones', fn (Builder $e) => $e
            ->whereIn('id_tramite_area', $areas)
            ->where('estado', $estado->value));
    }

    private function mensajeVacio(): string
    {
        return match ($this->pestana) {
            'recibir' => 'No hay solicitudes nuevas por recibir.',
            'emitir' => 'No hay expedientes conformes esperando su constancia.',
            'firma' => 'No hay constancias en firma del director.',
            'entregar' => 'No hay constancias por entregar.',
            'evaluacion' => 'No hay expedientes en evaluación de las áreas.',
            'pendientes' => 'Tu área no tiene expedientes por evaluar.',
            'observados' => 'Tu área no tiene expedientes observados esperando la corrección del estudiante.',
            'conformes' => 'Tu área aún no dio conformidad a ningún expediente.',
            default => 'No hay expedientes.',
        };
    }
}
