<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Area;
use App\Models\Tramite\Evaluacion;
use App\Models\Tramite\Expediente;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Indicadores del módulo para un periodo: las solicitudes registradas entre dos fechas (opcionalmente de un tipo)
 * y la situación en que están hoy. Todo se calcula sobre ese mismo grupo de expedientes, así los totales cuadran
 * entre el resumen, los meses, los tipos y el Excel.
 *
 *   registradas = entregadas + en trámite + anuladas
 *   recaudado   = monto de las no anuladas (al anular, el pago queda libre y lo cuenta la solicitud que lo use)
 *   atención    = días del registro a la firma de la constancia, de las que ya se firmaron
 */
class ReporteTramite
{
    private const MESES = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Set', 'Oct', 'Nov', 'Dic'];

    public readonly CarbonImmutable $desde;

    public readonly CarbonImmutable $hasta;

    /** @var Collection<int, Expediente>|null */
    private ?Collection $expedientes = null;

    public function __construct(CarbonInterface $desde, CarbonInterface $hasta, public readonly ?int $idTipo = null)
    {
        $this->desde = CarbonImmutable::instance($desde)->startOfDay();
        $this->hasta = CarbonImmutable::instance($hasta)->endOfDay();
    }

    /** Expedientes registrados en el periodo; base de todos los indicadores y del detalle del Excel. */
    public function consulta(): Builder
    {
        return Expediente::query()
            ->whereBetween('created_at', [$this->desde, $this->hasta])
            ->when($this->idTipo, fn (Builder $q, int $idTipo) => $q->where('id_tramite_tipo', $idTipo));
    }

    /**
     * Totales del periodo.
     *
     * @return array{registradas: int, entregadas: int, en_tramite: int, anuladas: int, observadas: int, listas: int,
     *               con_observaciones: int, recaudado: float, monto_anuladas: float, dias_atencion: ?float}
     */
    public function resumen(): array
    {
        $expedientes = $this->expedientes();
        $anuladas = $expedientes->where('estado', EstadoExpediente::Anulado);

        return $this->contar($expedientes) + [
            'observadas' => $expedientes->where('estado', EstadoExpediente::Observado)->count(),
            'listas' => $expedientes->where('estado', EstadoExpediente::Listo)->count(),
            'con_observaciones' => $this->consulta()
                ->whereHas('evaluaciones', fn (Builder $q) => $q->where('veces_observado', '>', 0))
                ->count(),
            'monto_anuladas' => (float) $anuladas->sum('monto'),
        ];
    }

    /**
     * Una fila por mes del periodo, aunque no tenga solicitudes.
     *
     * @return list<array{mes: string, registradas: int, entregadas: int, en_tramite: int, anuladas: int}>
     */
    public function porMes(): array
    {
        $porMes = $this->expedientes()->groupBy(fn (Expediente $e) => $e->created_at->format('Y-m'));
        $variosAnios = $this->desde->year !== $this->hasta->year;
        $filas = [];

        foreach (CarbonPeriod::create($this->desde->startOfMonth(), '1 month', $this->hasta->startOfMonth()) as $mes) {
            $grupo = $porMes->get($mes->format('Y-m'), collect());
            $etiqueta = self::MESES[$mes->month - 1].($variosAnios ? ' '.$mes->year : '');
            $conteo = $this->contar($grupo);

            $filas[] = [
                'mes' => $etiqueta,
                'registradas' => $conteo['registradas'],
                'entregadas' => $conteo['entregadas'],
                'en_tramite' => $conteo['en_tramite'],
                'anuladas' => $conteo['anuladas'],
            ];
        }

        return $filas;
    }

    /**
     * Una fila por tipo de constancia con solicitudes en el periodo, de la más pedida a la menos.
     *
     * @return list<array{tipo: string, registradas: int, entregadas: int, en_tramite: int, anuladas: int, recaudado: float, dias_atencion: ?float}>
     */
    public function porTipo(): array
    {
        return $this->expedientes()
            ->groupBy('id_tramite_tipo')
            ->map(fn (Collection $grupo) => ['tipo' => $grupo->first()->tipo->nombre] + $this->contar($grupo))
            ->sortBy([['registradas', 'desc'], ['tipo', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Evaluación de cada área que revisa expedientes, sobre las solicitudes del periodo.
     * Pendientes: las que el área aún no da por conformes en expedientes que siguen abiertos.
     * Días hasta la conformidad: desde que Secretaría deriva el expediente; incluye lo que tardó el estudiante en subsanar.
     *
     * @return list<array{area: string, revisiones: int, conformes: int, observaciones: int, pendientes: int, dias_conformidad: ?float}>
     */
    public function porArea(): array
    {
        $evaluaciones = Evaluacion::query()
            ->whereIn('id_tramite_expediente', $this->consulta()->select('id_tramite_expediente'))
            ->with('expediente:id_tramite_expediente,estado')
            ->get();

        // Las áreas activas, y las que ya no lo están pero revisaron solicitudes del periodo
        return Area::query()->evaluadoras()
            ->where(fn (Builder $q) => $q->where('activo', true)->orWhereIn('id_tramite_area', $evaluaciones->pluck('id_tramite_area')->unique()))
            ->orderBy('id_tramite_area')
            ->get()
            ->map(function (Area $area) use ($evaluaciones) {
                $delArea = $evaluaciones->where('id_tramite_area', $area->id_tramite_area);
                $conformes = $delArea->where('estado', EstadoEvaluacion::Conforme);

                return [
                    'area' => $area->nombre,
                    'revisiones' => $delArea->count(),
                    'conformes' => $conformes->count(),
                    'observaciones' => (int) $delArea->sum('veces_observado'),
                    'pendientes' => $delArea
                        ->filter(fn (Evaluacion $e) => $e->estado !== EstadoEvaluacion::Conforme && ! $e->expediente->estado->esFinal())
                        ->count(),
                    'dias_conformidad' => $this->promedioDias($conformes, 'created_at', 'evaluado_at'),
                ];
            })
            ->all();
    }

    /* ------------------------------------------------------------------ Apoyo */

    /** @return Collection<int, Expediente> */
    private function expedientes(): Collection
    {
        return $this->expedientes ??= $this->consulta()
            ->with('tipo:id_tramite_tipo,nombre')
            ->get(['id_tramite_expediente', 'id_tramite_tipo', 'estado', 'monto', 'created_at', 'firmado_at']);
    }

    /**
     * @param  Collection<int, Expediente>  $grupo
     * @return array{registradas: int, entregadas: int, en_tramite: int, anuladas: int, recaudado: float, dias_atencion: ?float}
     */
    private function contar(Collection $grupo): array
    {
        $anuladas = $grupo->where('estado', EstadoExpediente::Anulado);
        $firmadas = $grupo->filter(fn (Expediente $e) => $e->firmado_at !== null && $e->estado !== EstadoExpediente::Anulado);

        return [
            'registradas' => $grupo->count(),
            'entregadas' => $grupo->where('estado', EstadoExpediente::Entregado)->count(),
            'en_tramite' => $grupo->filter(fn (Expediente $e) => ! $e->estado->esFinal())->count(),
            'anuladas' => $anuladas->count(),
            'recaudado' => (float) $grupo->where('estado', '!=', EstadoExpediente::Anulado)->sum('monto'),
            'dias_atencion' => $this->promedioDias($firmadas, 'created_at', 'firmado_at'),
        ];
    }

    /** Promedio en días (con un decimal) entre dos fechas de cada registro, o null si no hay ninguno. */
    private function promedioDias(Collection $registros, string $inicio, string $fin): ?float
    {
        $dias = $registros
            ->filter(fn ($r) => $r->{$inicio} !== null && $r->{$fin} !== null)
            ->map(fn ($r) => $r->{$inicio}->diffInMinutes($r->{$fin}) / 1440);

        return $dias->isEmpty() ? null : round($dias->avg(), 1);
    }
}
