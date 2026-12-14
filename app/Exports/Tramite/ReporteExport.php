<?php

namespace App\Exports\Tramite;

use App\Services\Tramite\ReporteTramite;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Reporte del módulo en Excel: lo mismo que la pantalla de reportes (resumen, constancias emitidas por mes, por
 * tipo, por área), las solicitudes por mes de registro y el detalle de los expedientes del periodo.
 */
class ReporteExport implements WithMultipleSheets
{
    public function __construct(
        private readonly ReporteTramite $reporte,
        private readonly string $periodo,
        private readonly string $tipo,
    ) {
    }

    public function sheets(): array
    {
        $r = $this->reporte->resumen();
        $meses = $this->reporte->porMes();
        $emitidas = $this->reporte->emitidasPorMes();
        $series = $emitidas['series'];
        $tipos = $this->reporte->porTipo();
        $areas = $this->reporte->porArea();

        return [
            new TablaExport('Resumen', ['Indicador', 'Valor'], [
                ['Periodo', $this->periodo],
                ['Constancias', $this->tipo],
                ['Solicitudes registradas', $r['registradas']],
                ['Entregadas', $r['entregadas']],
                ['En trámite', $r['en_tramite']],
                ['En trámite: observadas ahora', $r['observadas']],
                ['En trámite: listas para recoger', $r['listas']],
                ['Anuladas', $r['anuladas']],
                ['Observadas alguna vez', $r['con_observaciones']],
                ['Recaudado (sin anuladas)', $this->soles($r['recaudado'])],
                ['Monto de las anuladas', $this->soles($r['monto_anuladas'])],
                ['Atención promedio, del registro a la firma (días)', $r['dias_atencion'] ?? '—'],
            ]),
            new TablaExport('Emitidas por mes', ['Mes', ...array_column($series, 'nombre'), 'Total'],
                array_map(function (string $mes, int $i) use ($series) {
                    $fila = array_map(fn (array $serie) => $serie['datos'][$i], $series);

                    return [$mes, ...$fila, array_sum($fila)];
                }, $emitidas['meses'], array_keys($emitidas['meses']))),
            new TablaExport('Por mes', ['Mes', 'Registradas', 'Entregadas', 'En trámite', 'Anuladas'],
                array_map(fn (array $m) => array_values($m), $meses)),
            new TablaExport('Por tipo',
                ['Constancia', 'Registradas', 'Entregadas', 'En trámite', 'Anuladas', 'Recaudado', 'Atención promedio (días)'],
                array_map(fn (array $t) => [$t['tipo'], $t['registradas'], $t['entregadas'], $t['en_tramite'], $t['anuladas'], $t['recaudado'], $t['dias_atencion']], $tipos),
                ['F' => TablaExport::SOLES, 'G' => TablaExport::DIAS]),
            new TablaExport('Por área',
                ['Área', 'Revisiones', 'Conformes', 'Observaciones', 'Pendientes', 'Días hasta la conformidad'],
                array_map(fn (array $a) => array_values($a), $areas),
                ['F' => TablaExport::DIAS]),
            new ExpedientesExport($this->reporte->consulta()),
        ];
    }

    private function soles(float $monto): string
    {
        return 'S/ '.number_format($monto, 2);
    }
}
