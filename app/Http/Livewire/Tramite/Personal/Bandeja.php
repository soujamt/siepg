<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Enums\Tramite\AccionMovimiento;
use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Http\Livewire\Tramite\ConPaginacion;
use App\Models\Tramite\Evaluacion;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Models\Usuario;
use App\Services\Tramite\AreasDelUsuario;
use App\Services\Tramite\Colas;
use App\Services\Tramite\Estudios;
use App\Services\Tramite\Paginacion;
use App\Services\Tramite\Ruta;
use App\Services\Tramite\Texto;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Carbon;
use Livewire\Component;

/**
 * Los expedientes del personal, en pestañas con su cuenta. Sirve a las tres secciones:
 *
 *   recepcion    Secretaría: lo que espera un paso suyo (recibir, emitir, firma, entrega) y lo que está en revisión
 *   evaluacion   Coordinación y Contabilidad: lo que les toca revisar (y a Coordinación, informar) y lo que ya revisaron
 *   expedientes  todos los que el usuario puede ver, con un buscador y un filtro por constancia
 *
 * Las dos primeras son trabajo por hacer y no llevan buscador: para eso está la ventanilla (Ctrl K), en la barra de arriba.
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

    /** Pestaña => [qué hay y qué hacer con ellos; título de sus dos últimas columnas]. */
    private const PESTANAS = [
        'recibir' => ['Solicitudes nuevas: revisa que el pago y los documentos correspondan y recíbelas. Van de la más antigua a la más reciente.', 'Llegó', 'En espera'],
        'emitir' => ['Ya tienen los dos informes: genera la constancia, imprímela y llévala a firma.', 'Llegó', 'En espera'],
        'firma' => ['Las que llevaste al director. Cuando vuelvan firmadas, registra la firma.', 'Llegó', 'En espera'],
        'entregar' => ['Firmadas: esperan que las recojan.', 'Llegó', 'En espera'],
        'revision' => ['Siguen su ruta en otras oficinas o esperan al estudiante. No te toca hacer nada.', 'Recibida', 'Lo tiene'],
        'revisar' => ['Es tu turno en la ruta: revisa la solicitud y el récord académico, y apruébalos u obsérvalos. Van del que más espera al más reciente.', 'Llegó', 'En espera'],
        'informar' => ['Ya pasaron por Contabilidad: genera el informe para Dirección.', 'Llegó', 'En espera'],
        'observados' => ['Los observaste y esperan que el estudiante los corrija. No te toca hacer nada hasta que vuelvan.', 'Observado', 'En espera'],
        'con_deuda' => ['Les informaste un saldo pendiente. Vuelven a «Por revisar» cuando avisen que pagaron.', 'Informado', 'En espera'],
        'atendidos' => ['Los que ya revisaste. Siguen su camino en otras oficinas.', 'Atendido', 'Lo tiene'],
    ];

    /** Lo que dice una pestaña sin expedientes: [título, qué llegará ahí]. */
    private const NADA = [
        'recibir' => ['No hay solicitudes nuevas', 'Cuando un estudiante envíe la suya, aparecerá aquí y en el contador del menú.'],
        'emitir' => ['Ninguna constancia por emitir', 'Llegan aquí cuando Coordinación genera el informe para Dirección.'],
        'firma' => ['Ninguna constancia en firma', 'Las que lleves al director esperan aquí hasta que registres la firma.'],
        'entregar' => ['Ninguna constancia por entregar', 'Llegan aquí cuando registras la firma del director.'],
        'revision' => ['Ninguno en revisión', 'Aquí sigues los que recibiste mientras los revisan Coordinación y Contabilidad.'],
        'revisar' => ['No te queda ninguno por revisar', 'Cuando llegue otro, aparecerá aquí y en el contador del menú.'],
        'informar' => ['Ningún informe pendiente', 'Llegan aquí cuando Contabilidad informa que no hay deuda.'],
        'observados' => ['Nadie tiene algo por corregir', 'Los que observes esperan aquí hasta que el estudiante los corrija.'],
        'con_deuda' => ['Nadie tiene un saldo pendiente', 'Cuando informes una deuda, el expediente espera aquí hasta que el estudiante avise que pagó.'],
        'atendidos' => ['Todavía no atendiste ninguno', 'Los que revises quedan aquí mientras siguen su camino.'],
        'todos' => ['No hay ningún expediente', 'Cuando un estudiante pida su primera constancia, aparecerá aquí.'],
        'abiertos' => ['Ninguno está en trámite', 'Los que se pidan aparecerán aquí hasta que se entreguen.'],
        'entregados' => ['Todavía no se entrega ninguno', 'Cuando registres la entrega de una constancia, su expediente queda aquí.'],
        'anulados' => ['Ningún expediente anulado', 'Si anulas uno, queda aquí con el motivo.'],
    ];

    public string $seccion = 'expedientes';

    public string $pestana = '';

    /** Solo en Expedientes. */
    public string $buscar = '';

    /** id_tramite_tipo elegido, o vacío para todos. Solo en Expedientes. */
    public $tipo = '';

    public function mount(string $seccion): void
    {
        abort_unless(array_key_exists($seccion, self::SECCIONES), 404);

        $this->seccion = $seccion;
        $this->autorizar();

        if (! array_key_exists($this->pestana, $this->pestanas())) {
            $this->pestana = app(Colas::class)->alEntrar($this->usuario(), $seccion) ?? array_key_first($this->pestanas());
        }
    }

    /** La dirección guarda la pestaña, los filtros y la página: «Volver» desde un expediente regresa a la misma vista. */
    protected function queryString(): array
    {
        return [
            'pestana' => ['except' => ''],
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
        $enCola = isset(Colas::COLAS[$this->pestana]);
        [, $filtro, $orden] = $pestanas[$this->pestana];

        $expedientes = $this->consulta()
            ->tap($filtro)
            ->conEspera()
            ->with(['tipo', 'persona', 'evaluaciones.area', ...Estudios::USA, 'ultimoMovimiento'])
            ->when($this->pestana === 'anulados', fn (Builder $q) => $q->with(['movimientos' => fn ($q) => $q->where('accion', AccionMovimiento::Anular->value)->with('area')]))
            ->tap($orden)
            ->paginate($this->filasPorPagina());

        $cuentas = array_map(fn (array $p) => $this->consulta()->tap($p[1])->count(), $pestanas);
        $filtrando = trim($this->buscar) !== '' || filled($this->tipo);
        $propias = array_intersect_key($cuentas, Colas::COLAS);

        return view('tramite.livewire.personal.bandeja', [
            'titulo' => $this->titulo(),
            'descripcion' => $this->descripcion(),
            'expedientes' => $expedientes,
            'pestanas' => collect($pestanas)->map(fn (array $p, string $clave) => ['texto' => $p[0], 'cantidad' => $cuentas[$clave], 'tuya' => isset(Colas::COLAS[$clave])])->all(),
            'sobre' => self::PESTANAS[$this->pestana] ?? null,
            'fecha' => $this->fecha(...),
            'hacer' => Colas::HACER[$this->pestana] ?? 'Ver',
            'nada' => self::NADA[$this->pestana],
            // Ninguna de sus colas tiene algo: es el único vacío que lleva la figura
            'alDia' => $enCola && array_sum($propias) === 0,
            'tipos' => $this->seccion === 'expedientes' ? Tipo::query()->orderBy('orden')->orderBy('nombre')->get() : collect(),
            'filtrando' => $filtrando,
            'primeraVez' => $this->seccion === 'expedientes' && ! $filtrando && $cuentas['todos'] === 0,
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

    private function titulo(): string
    {
        return ['recepcion' => 'Bandeja de Secretaría', 'evaluacion' => 'Por atender', 'expedientes' => 'Expedientes'][$this->seccion];
    }

    private function descripcion(): string
    {
        $oficinas = app(AreasDelUsuario::class)->de($this->usuario())->where('evalua', true)->pluck('nombre')->all();

        return match ($this->seccion) {
            'recepcion' => 'Lo que espera a Secretaría Académica: recibir, emitir, firmar y entregar.',
            'evaluacion' => 'Lo que espera a '.Texto::enumerar($oficinas).' en la ruta de cada expediente.',
            default => 'Quién tiene cada expediente y cuánto lleva.',
        };
    }

    /** Expedientes que el usuario puede ver; en Expedientes, con el buscador y el filtro aplicados. */
    private function consulta(): Builder
    {
        $consulta = Expediente::query()->visiblesPara($this->usuario());

        return $this->seccion !== 'expedientes' ? $consulta : $consulta
            ->buscar($this->buscar)
            ->when(filled($this->tipo), fn (Builder $q) => $q->where('id_tramite_tipo', (int) $this->tipo));
    }

    /**
     * Pestañas de la sección: clave => [texto, filtro, orden]. Las colas de trabajo (App\Services\Tramite\Colas) y lo que
     * espera al estudiante van del que más espera al más reciente; lo demás, de lo último a lo primero.
     *
     * @return array<string, array{0: string, 1: Closure(Builder): void, 2: Closure(Builder): void}>
     */
    private function pestanas(): array
    {
        $colas = app(Colas::class);
        $usuario = $this->usuario();
        $estado = fn (EstadoExpediente ...$estados) => fn (Builder $q) => $q->enEstado($estados);

        $espera = fn (Builder $q) => $q->orderBy('espera_desde')->orderBy('id_tramite_expediente');
        $ultimos = fn (string $columna) => fn (Builder $q) => $q->orderByDesc($columna)->orderByDesc('id_tramite_expediente');

        $cola = fn (string $clave) => [Colas::COLAS[$clave][0], $colas->filtro($clave, $usuario), $espera];
        $seguimiento = fn (string $clave) => in_array($clave, $colas->seguimientoDe($usuario), true)
            ? [Colas::SEGUIMIENTO[$clave][0], $colas->filtroSeguimiento($clave, $usuario), $espera]
            : null;

        return match ($this->seccion) {
            'recepcion' => [
                'recibir' => $cola('recibir'),
                'emitir' => $cola('emitir'),
                'firma' => $cola('firma'),
                'entregar' => $cola('entregar'),
                'revision' => ['En revisión', $estado(...EstadoExpediente::enRevision()), $ultimos('recibido_at')],
            ],
            'evaluacion' => array_filter([
                'revisar' => $cola('revisar'),
                'informar' => in_array('informar', $colas->del($usuario), true) ? $cola('informar') : null,
                'observados' => $seguimiento('observados'),
                'con_deuda' => $seguimiento('con_deuda'),
                'atendidos' => ['Atendidos', $this->atendidos($colas, $usuario), $ultimos('atendido_at')],
            ]),
            default => [
                'todos' => ['Todos', fn (Builder $q) => $q, $ultimos('created_at')],
                'abiertos' => ['En trámite', fn (Builder $q) => $q->abiertos(), $ultimos('created_at')],
                'entregados' => ['Entregados', $estado(EstadoExpediente::Entregado), $ultimos('entregado_at')],
                'anulados' => ['Anulados', $estado(EstadoExpediente::Anulado), $ultimos('anulado_at')],
            ],
        };
    }

    /** Los que su área ya aprobó y no volvieron a ella (a Coordinación le vuelven para el informe). Agrega atendido_at. */
    private function atendidos(Colas $colas, Usuario $usuario): Closure
    {
        $areas = app(AreasDelUsuario::class)->evaluadoras($usuario);

        return fn (Builder $q) => $q
            ->tap($colas->revisadosPorMiArea($usuario, EstadoEvaluacion::Conforme))
            ->whereNot(fn (Builder $q) => $q->tap($colas->todas($usuario)))
            ->select($q->qualifyColumn('*'))
            ->addSelect(['atendido_at' => Evaluacion::query()
                ->selectRaw('MAX(tramite_evaluacion.evaluado_at)')
                ->whereColumn('tramite_evaluacion.id_tramite_expediente', 'tramite_expediente.id_tramite_expediente')
                ->whereIn('tramite_evaluacion.id_tramite_area', $areas),
            ]);
    }

    /** La fecha de la fila, según lo que dice su columna. */
    private function fecha(Expediente $expediente): ?\DateTimeInterface
    {
        if ($this->pestana === 'atendidos') {
            $atendido = $expediente->atendido_at ? Carbon::parse($expediente->atendido_at) : null;
            $informa = app(AreasDelUsuario::class)->perteneceA($this->usuario(), Ruta::INFORME);

            // Coordinación termina con el informe para Dirección, no con la revisión
            return $informa && $expediente->informado_at?->greaterThan($atendido) ? $expediente->informado_at : $atendido;
        }

        return $this->pestana === 'revision' ? $expediente->recibido_at : $expediente->espera()?->desde;
    }
}
