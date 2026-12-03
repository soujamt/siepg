<?php

namespace App\Exports\Tramite;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Hoja simple de un libro: título, encabezados y filas ya calculadas, con el formato común del módulo.
 * Los ceros se escriben como 0 (WithStrictNullComparison), no como celdas vacías.
 *
 *   new TablaExport('Por mes', ['Mes', 'Registradas'], [['Ene', 3], ...], ['B' => '#,##0'])
 */
class TablaExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithEvents, WithHeadings, WithStrictNullComparison, WithTitle
{
    use HojaConEncabezado;

    public const ENTERO = '#,##0';

    public const SOLES = '"S/ "#,##0.00';

    public const DIAS = '0.0';

    /**
     * @param  list<string>  $encabezados
     * @param  list<list<mixed>>  $filas
     * @param  array<string, string>  $formatos  columna => formato de número
     */
    public function __construct(
        private readonly string $titulo,
        private readonly array $encabezados,
        private readonly array $filas,
        private readonly array $formatos = [],
    ) {
    }

    public function array(): array
    {
        return $this->filas;
    }

    public function headings(): array
    {
        return $this->encabezados;
    }

    public function title(): string
    {
        return $this->titulo;
    }

    public function columnFormats(): array
    {
        return $this->formatos;
    }
}
