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

    /**
     * EXP-2026-0001 para expedientes; CNA816 para constancias (como las de la Oficina de Posgrado: la sigla del tipo
     * y el número, que es uno solo para todas); 271/JBDP para los informes de Contabilidad (como los del Área
     * contable: el número y las iniciales de quien firma) y 012-2026-COORD-EPG para los de Coordinación.
     *
     * @param  string  $marca  las iniciales de quien firma el informe de Contabilidad, o la sigla del tipo de constancia
     */
    public function formatear(int $anio, int $numero, string $marca = ''): string
    {
        return match ($this) {
            self::Expediente => sprintf('EXP-%d-%04d', $anio, $numero),
            self::Constancia => sprintf('%s%03d', $marca !== '' ? $marca : 'C', $numero),
            self::InformeContabilidad => sprintf('%03d', $numero).($marca !== '' ? '/'.$marca : ''),
            self::InformeCoordinacion => sprintf('%03d-%d-%s-EPG', $numero, $anio, $this->sigla()),
        };
    }

    /** Lo que sigue al número: "/JBDP" o "-2026-COORD-EPG", para mostrarlo junto al campo del número. */
    public function sufijo(int $anio, string $marca = ''): string
    {
        return preg_replace('/^\d+/', '', $this->formatear($anio, 1, $marca));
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
            self::InformeCoordinacion => 'COORD',
            default => '',
        };
    }
}
