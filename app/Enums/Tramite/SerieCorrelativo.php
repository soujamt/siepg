<?php

namespace App\Enums\Tramite;

use App\Models\Tramite\Area;
use InvalidArgumentException;

/**
 * Series numeradas por año (tramite_correlativo.serie) y cómo se escribe cada número.
 */
enum SerieCorrelativo: string
{
    case Expediente = 'expediente';
    case Constancia = 'constancia';
    case InformeContabilidad = 'informe_contabilidad';
    case InformeCoordinacion = 'informe_coordinacion';

    /** EXP-2026-0001 para expedientes, C2026-0039 para constancias (como el ejemplo de la EPG) y 012-2026-CONT-EPG para informes. */
    public function formatear(int $anio, int $numero): string
    {
        return match ($this) {
            self::Expediente => sprintf('EXP-%d-%04d', $anio, $numero),
            self::Constancia => sprintf('C%d-%04d', $anio, $numero),
            self::InformeContabilidad, self::InformeCoordinacion => sprintf('%03d-%d-%s-EPG', $numero, $anio, $this->sigla()),
        };
    }

    /** Lo que sigue al número: "-2026-CONT-EPG", para mostrarlo junto al campo del número. */
    public function sufijo(int $anio): string
    {
        return preg_replace('/^\d+/', '', $this->formatear($anio, 1));
    }

    /** Serie de los informes de un área. */
    public static function informeDe(string $codigoArea): self
    {
        return match ($codigoArea) {
            Area::CONTABILIDAD => self::InformeContabilidad,
            Area::COORDINACION => self::InformeCoordinacion,
            default => throw new InvalidArgumentException("El área {$codigoArea} no hace informes."),
        };
    }

    private function sigla(): string
    {
        return match ($this) {
            self::InformeContabilidad => 'CONT',
            self::InformeCoordinacion => 'COORD',
            default => '',
        };
    }
}
