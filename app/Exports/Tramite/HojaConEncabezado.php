<?php

namespace App\Exports\Tramite;

use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Formato común de las hojas del módulo: encabezado en negrita con fondo, primera fila fija
 * y filtros en cada columna, para ordenar y filtrar apenas se abre en Excel.
 * La clase que lo usa implementa WithEvents.
 */
trait HojaConEncabezado
{
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $hoja = $event->sheet->getDelegate();
                $columna = $hoja->getHighestColumn();

                $hoja->getStyle("A1:{$columna}1")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1B84FF']],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $hoja->getRowDimension(1)->setRowHeight(22);
                $hoja->freezePane('A2');
                $hoja->setAutoFilter("A1:{$columna}".$hoja->getHighestRow());
            },
        ];
    }

    /** Fecha y hora como fecha de Excel (se ordena y filtra bien), o vacío. */
    private function fecha(?\DateTimeInterface $fecha): float|string
    {
        return $fecha ? \PhpOffice\PhpSpreadsheet\Shared\Date::dateTimeToExcel($fecha) : '';
    }
}
