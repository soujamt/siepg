<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Http\Livewire\Tramite\ConPaginacion;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Models\Usuario;
use App\Services\Tramite\Colas;
use App\Services\Tramite\Paginacion;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

/**
 * Bandeja del personal: pestañas con contador, buscador y filtro por constancia. Sirve a las tres secciones:
 *
 *   recepcion    Secretaría: lo que espera un paso suyo (recibir, emitir, firma, entrega) y lo que está en revisión
 *   evaluacion   Coordinación y Contabilidad: lo que les toca revisar (y a Coordinación, informar) y lo que ya revisaron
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
        foreach (array_intersect_key($this->pestanas(), Colas::COLAS) as $clave => [, $filtro]) {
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
            ->conEspera()
            ->with(['tipo', 'persona', 'evaluaciones.area', 'admitido.programa_proceso.programa_plan.programa'])
            ->orderBy('created_at', $orden)
            ->orderBy('id_tramite_expediente', $orden)
            ->paginate($this->filasPorPagina());

        return view('tramite.livewire.personal.bandeja', [
            'expedientes' => $expedientes,
            'pestanas' => collect($pestanas)->map(fn (array $p) => [$p[0], $this->consulta()->tap($p[1])->count(), $p[3]])->all(),
            'ayuda' => $this->ayuda(),
            'colas' => array_keys(array_intersect_key($pestanas, Colas::COLAS)),
            'conEspera' => ! in_array($this->pestana, ['entregados', 'anulados', 'todos'], true),
            'tipos' => Tipo::query()->orderBy('orden')->orderBy('nombre')->get(),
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
     * Pestañas de la sección: clave => [texto, filtro, orden, tono]. Las colas de trabajo (App\Services\Tramite\Colas)
     * van de la más antigua a la más reciente.
     *
     * @return array<string, array{0: string, 1: Closure(Builder): void, 2: 'asc'|'desc', 3: string}>
     */
    private function pestanas(): array
    {
        $estado = fn (EstadoExpediente ...$estados) => fn (Builder $q) => $q->enEstado($estados);
        $colas = app(Colas::class);
        $cola = fn (string $clave) => [Colas::COLAS[$clave][0], $colas->filtro($clave, $this->usuario()), 'asc', Colas::COLAS[$clave][3]];
        $seguimiento = fn (string $clave) => in_array($clave, $colas->seguimientoDe($this->usuario()), true)
            ? [Colas::SEGUIMIENTO[$clave][0], $colas->filtroSeguimiento($clave, $this->usuario()), 'desc', Colas::SEGUIMIENTO[$clave][2]]
            : null;

        return match ($this->seccion) {
            'recepcion' => [
                'recibir' => $cola('recibir'),
                'emitir' => $cola('emitir'),
                'firma' => $cola('firma'),
                'entregar' => $cola('entregar'),
                'revision' => ['En revisión', $estado(...EstadoExpediente::enRevision()), 'asc', 'tono-gris'],
            ],
            'evaluacion' => array_filter([
                'revisar' => $cola('revisar'),
                'informar' => in_array('informar', $colas->del($this->usuario()), true) ? $cola('informar') : null,
                'observados' => $seguimiento('observados'),
                'con_deuda' => $seguimiento('con_deuda'),
                'atendidos' => ['Atendidos', $colas->revisadosPorMiArea($this->usuario(), EstadoEvaluacion::Conforme), 'desc', 'tono-gris'],
            ]),
            default => [
                'abiertos' => ['En trámite', fn (Builder $q) => $q->abiertos(), 'desc', 'tono-azul'],
                'entregados' => ['Entregados', $estado(EstadoExpediente::Entregado), 'desc', 'tono-verde'],
                'anulados' => ['Anulados', $estado(EstadoExpediente::Anulado), 'desc', 'tono-gris'],
                'todos' => ['Todos', fn (Builder $q) => $q, 'desc', 'tono-gris'],
            ],
        };
    }

    /** Qué hay en la pestaña y qué hacer con ellos, arriba de la tabla. */
    private function ayuda(): string
    {
        return match ($this->pestana) {
            'recibir' => 'Solicitudes nuevas de los estudiantes. Revisa que el pago y los documentos correspondan y recíbelas.',
            'emitir' => 'Coordinación y Contabilidad ya hicieron sus informes. Genera la constancia y llévala a firma del director.',
            'firma' => 'Constancias en firma del director. Cuando vuelvan firmadas, registra la firma: se avisa al estudiante.',
            'entregar' => 'Constancias firmadas que esperan al estudiante. Registra quién la recibe cuando la recojan.',
            'revision' => 'Están en Coordinación Académica o en Contabilidad. Volverán a ti cuando estén los dos informes.',
            'revisar' => 'Es tu turno en la ruta: revisa cada expediente y apruébalo u obsérvalo.',
            'informar' => 'Ya pasaron por Contabilidad sin deuda. Emite el informe para Dirección y pasan a Secretaría.',
            'observados' => 'Los observaste y los tiene el estudiante para corregir. Volverán a «Por revisar» cuando suba la corrección.',
            'con_deuda' => 'Tienen un saldo pendiente. Volverán a «Por revisar» cuando el estudiante pague y avise.',
            'atendidos' => 'Los que ya revisaste, del más reciente al más antiguo.',
            'abiertos' => 'Los que siguen en la ruta, con quién los tiene y cuánto llevan en su paso.',
            'entregados' => 'Constancias ya entregadas: el expediente terminó.',
            'anulados' => 'Expedientes anulados, con el motivo en su detalle.',
            default => 'Todos los expedientes que puedes ver.',
        };
    }

    private function mensajeVacio(): string
    {
        return match ($this->pestana) {
            'recibir' => 'No hay solicitudes nuevas por recibir.',
            'emitir' => 'No hay expedientes conformes esperando su constancia.',
            'firma' => 'No hay constancias en firma del director.',
            'entregar' => 'No hay constancias por entregar.',
            'revision' => 'No hay expedientes en revisión de Coordinación o Contabilidad.',
            'revisar' => 'No tienes expedientes por revisar.',
            'informar' => 'No hay expedientes esperando el informe para Dirección.',
            'observados' => 'No hay expedientes observados esperando la corrección del estudiante.',
            'con_deuda' => 'No hay expedientes esperando el pago de una deuda.',
            'atendidos' => 'Aún no revisaste ningún expediente.',
            default => 'No hay expedientes.',
        };
    }
}
