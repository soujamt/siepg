<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Exports\Tramite\ReporteExport;
use App\Models\Tramite\Tipo;
use App\Services\Tramite\ReporteTramite;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Indicadores del módulo para Secretaría y Administración (gate tramite.reportes): solicitudes registradas
 * en un periodo y su situación de hoy, por tipo de constancia y por área que evalúa (ReporteTramite), con el
 * gráfico de las constancias emitidas cada mes por tipo. El periodo y el tipo viven en la URL; el Excel lleva el
 * resumen, las tablas y el detalle de los expedientes. Si no hay nada en el periodo, un solo mensaje lo dice.
 */
class Reportes extends Component
{
    use AuthorizesRequests;

    public const PERIODOS = [
        'anio' => 'Este año',
        'mes' => 'Este mes',
        'dias-30' => 'Últimos 30 días',
        'anio-anterior' => 'Año anterior',
        'personalizado' => 'Personalizado',
    ];

    /** Más de esto y el gráfico por mes deja de leerse. */
    private const MESES_MAXIMOS = 24;

    public string $periodo = 'anio';

    /** Fechas Y-m-d del periodo. Con un periodo predefinido se calculan; con "personalizado" las elige el usuario. */
    public $desde = '';

    public $hasta = '';

    /** id_tramite_tipo, o vacío para todos. */
    public $tipo = '';

    public function mount(): void
    {
        $this->authorize('tramite.reportes');

        if (! array_key_exists($this->periodo, self::PERIODOS)) {
            $this->periodo = 'anio';
        }

        if ($this->periodo === 'personalizado' && $this->rangoValido((string) $this->desde, (string) $this->hasta) !== null) {
            $this->periodo = 'anio';
        }

        $this->aplicarPeriodo();
        $this->updatedTipo();
    }

    /** En la URL van el periodo y el tipo; las fechas, solo si el periodo es personalizado. */
    protected function queryString(): array
    {
        $personalizado = $this->periodo === 'personalizado';

        return [
            'periodo' => ['except' => 'anio'],
            'desde' => ['except' => $personalizado ? '' : $this->desde],
            'hasta' => ['except' => $personalizado ? '' : $this->hasta],
            'tipo' => ['except' => ''],
        ];
    }

    public function hydrate(): void
    {
        $this->authorize('tramite.reportes');
    }

    public function updatedPeriodo(): void
    {
        $this->resetErrorBag('fechas');

        if (! array_key_exists($this->periodo, self::PERIODOS)) {
            $this->periodo = 'anio';
        }

        if ($this->periodo === 'personalizado') {
            $this->dispatchBrowserEvent('tramite-rango-abrir');

            return;
        }

        $this->aplicarPeriodo();
    }

    /** Un tipo que no existe (llega en la dirección) deja todas las constancias. */
    public function updatedTipo(): void
    {
        $this->tipo = is_scalar($this->tipo) && Tipo::query()->whereKey((int) $this->tipo)->exists() ? (string) (int) $this->tipo : '';
    }

    /**
     * Rango elegido en el calendario. Si coincide con un periodo predefinido, se muestra con ese nombre; si no sirve, lo dice
     * debajo y los números siguen siendo los del periodo de antes.
     */
    public function elegirRango(string $desde, string $hasta): void
    {
        $this->resetErrorBag('fechas');

        if ($error = $this->rangoValido($desde, $hasta)) {
            $this->addError('fechas', $error);

            return;
        }

        $this->desde = $desde;
        $this->hasta = $hasta;
        $this->periodo = collect(array_keys(self::PERIODOS))
            ->first(fn (string $clave) => self::rangoDe($clave) === [$desde, $hasta], 'personalizado');
    }

    public function exportar()
    {
        $this->authorize('tramite.reportes');

        $tipo = filled($this->tipo) ? Tipo::query()->find((int) $this->tipo)?->nombre : null;

        return Excel::download(
            new ReporteExport($this->reporte(), $this->descripcionPeriodo(), $tipo ?? 'Todas las constancias'),
            "reporte-tramite-{$this->desde}-al-{$this->hasta}.xlsx",
        );
    }

    public function render()
    {
        $reporte = $this->reporte();
        $grafico = $reporte->emitidasPorMes();

        return view('tramite.livewire.personal.reportes', [
            'resumen' => $reporte->resumen(),
            'grafico' => $grafico,
            'emitidas' => array_sum($grafico['totales']),
            'porTipo' => $reporte->porTipo(),
            'porArea' => $reporte->porArea(),
            'enPalabras' => $reporte->enPalabras(),
            'periodos' => self::PERIODOS,
            'tipos' => Tipo::query()->orderBy('orden')->orderBy('nombre')->get()->keyBy('id_tramite_tipo'),
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function reporte(): ReporteTramite
    {
        return new ReporteTramite(
            CarbonImmutable::parse($this->desde),
            CarbonImmutable::parse($this->hasta),
            filled($this->tipo) ? (int) $this->tipo : null,
        );
    }

    private function aplicarPeriodo(): void
    {
        [$this->desde, $this->hasta] = self::rangoDe($this->periodo) ?? [$this->desde, $this->hasta];
    }

    /** [desde, hasta] en Y-m-d de un periodo predefinido, o null para "personalizado". */
    private static function rangoDe(string $periodo): ?array
    {
        $hoy = CarbonImmutable::today();

        $rango = match ($periodo) {
            'anio' => [$hoy->startOfYear(), $hoy],
            'mes' => [$hoy->startOfMonth(), $hoy],
            'dias-30' => [$hoy->subDays(29), $hoy],
            'anio-anterior' => [$hoy->subYear()->startOfYear(), $hoy->subYear()->endOfYear()],
            default => null,
        };

        return $rango ? array_map(fn (CarbonImmutable $fecha) => $fecha->format('Y-m-d'), $rango) : null;
    }

    /** null si el rango sirve; si no, el motivo para el usuario. */
    private function rangoValido(string $desde, string $hasta): ?string
    {
        $inicio = $this->fecha($desde);
        $fin = $this->fecha($hasta);

        return match (true) {
            $inicio === null || $fin === null => 'Elige una fecha de inicio y una de fin.',
            $inicio->gt($fin) => 'La fecha de inicio debe ser anterior a la de fin.',
            $inicio->startOfMonth()->diffInMonths($fin->startOfMonth()) >= self::MESES_MAXIMOS => 'Elige un periodo de hasta 2 años.',
            default => null,
        };
    }

    private function fecha(string $texto): ?CarbonImmutable
    {
        $fecha = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $texto) ?: null, null, false);

        return $fecha && $fecha->format('Y-m-d') === $texto && $fecha->year >= 2000 && $fecha->year <= 2100 ? $fecha : null;
    }

    /** "Este año: 01/01/2026 al 03/12/2026" */
    private function descripcionPeriodo(): string
    {
        $rango = CarbonImmutable::parse($this->desde)->format('d/m/Y').' al '.CarbonImmutable::parse($this->hasta)->format('d/m/Y');

        return $this->periodo === 'personalizado' ? "Del {$rango}" : self::PERIODOS[$this->periodo].": {$rango}";
    }
}
