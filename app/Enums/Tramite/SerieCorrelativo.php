<?php

namespace App\Enums\Tramite;

/**
 * Series numeradas por año (tramite_correlativo.serie) y cómo se escribe cada número.
 */
enum SerieCorrelativo: string
{
    case Expediente = 'expediente';
    case Constancia = 'constancia';

    /** EXP-2026-0001 para expedientes, 039-2026-EPG para constancias. */
    public function formatear(int $anio, int $numero): string
    {
        return match ($this) {
            self::Expediente => sprintf('EXP-%d-%04d', $anio, $numero),
            self::Constancia => sprintf('%03d-%d-EPG', $numero, $anio),
        };
    }
}
