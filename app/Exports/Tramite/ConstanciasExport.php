<?php

namespace App\Exports\Tramite;

use App\Models\Tramite\Constancia;
use App\Services\Tramite\Actor;
use App\Services\Tramite\Identidad;
use App\Services\Tramite\Texto;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Libro de constancias en Excel, con los filtros que el usuario tenía en pantalla.
 * Recibe la consulta ya filtrada (Personal\Constancias) y la ordena por número.
 */
class ConstanciasExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithEvents, WithHeadings, WithMapping, WithTitle
{
    use HojaConEncabezado;

    private const FECHA = 'dd/mm/yyyy hh:mm';

    public function __construct(private readonly Builder $consulta)
    {
    }

    public function query(): Builder
    {
        return $this->consulta->conDetalle()->orderBy('anio')->orderBy('correlativo');
    }

    public function title(): string
    {
        return 'Constancias';
    }

    public function headings(): array
    {
        return [
            'N° de constancia', 'Constancia', 'Expediente', 'Estudiante', 'Documento', 'Código', 'Programa',
            'Emitida', 'Emitida por', 'Firmada', 'Entregada', 'Entregada a', 'Situación',
        ];
    }

    /** @param  Constancia  $constancia */
    public function map($constancia): array
    {
        $expediente = $constancia->expediente;

        return [
            $constancia->numero,
            $expediente->tipo->nombre,
            $expediente->codigo,
            Texto::titulo($expediente->persona->nombre_completo),
            Identidad::numero($expediente->persona),
            $expediente->estudios()->codigo(),
            $expediente->nombrePrograma(),
            $this->fecha($expediente->emitido_at ?? $constancia->created_at),
            $constancia->emitidoPor ? Actor::personal($constancia->emitidoPor)->nombre : '',
            $this->fecha($expediente->firmado_at),
            $this->fecha($expediente->entregado_at),
            $expediente->entregado_a,
            $expediente->estado->etiqueta(),
        ];
    }

    public function columnFormats(): array
    {
        return ['H' => self::FECHA, 'J' => self::FECHA, 'K' => self::FECHA];
    }
}
