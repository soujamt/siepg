<?php

namespace App\Exports\Tramite;

use App\Models\Tramite\Expediente;
use App\Services\Tramite\Estudios;
use App\Services\Tramite\Identidad;
use App\Services\Tramite\Texto;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Detalle de los expedientes de un reporte: una fila por solicitud, con sus fechas, pago y situación. */
class ExpedientesExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithEvents, WithHeadings, WithMapping, WithStrictNullComparison, WithTitle
{
    use HojaConEncabezado;

    private const FECHA = 'dd/mm/yyyy hh:mm';

    public function __construct(private readonly Builder $consulta)
    {
    }

    public function query(): Builder
    {
        return $this->consulta
            ->with([
                'tipo:id_tramite_tipo,nombre',
                'persona',
                ...Estudios::USA,
                'pago:id_pago,pago_operacion',
                'constancia:id_tramite_constancia,id_tramite_expediente,numero',
            ])
            ->orderBy('anio')
            ->orderBy('correlativo');
    }

    public function title(): string
    {
        return 'Expedientes';
    }

    public function headings(): array
    {
        return [
            'Expediente', 'Registrado', 'Constancia', 'Estudiante', 'Documento', 'Código', 'Programa', 'Situación',
            'Monto', 'Operación de pago', 'Recibido', 'Firmado', 'Entregado', 'Anulado', 'N° de constancia', 'Motivo de anulación',
        ];
    }

    /** @param  Expediente  $expediente */
    public function map($expediente): array
    {
        return [
            $expediente->codigo,
            $this->fecha($expediente->created_at),
            $expediente->tipo->nombre,
            Texto::titulo($expediente->persona?->nombre_completo),
            Identidad::numero($expediente->persona),
            $expediente->estudios()->codigo(),
            $expediente->nombrePrograma(),
            $expediente->estado->etiqueta(),
            (float) $expediente->monto,
            $expediente->pago?->pago_operacion,
            $this->fecha($expediente->recibido_at),
            $this->fecha($expediente->firmado_at),
            $this->fecha($expediente->entregado_at),
            $this->fecha($expediente->anulado_at),
            $expediente->constancia?->numero,
            $expediente->motivo_anulacion,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'B' => self::FECHA, 'I' => TablaExport::SOLES,
            'K' => self::FECHA, 'L' => self::FECHA, 'M' => self::FECHA, 'N' => self::FECHA,
        ];
    }
}
