<?php

namespace App\Enums\Tramite;

use App\Models\Tramite\Area;
use App\Services\Tramite\Ruta;

/**
 * Informes que el sistema genera en la ruta del expediente (tramite_informe.clase).
 */
enum ClaseInforme: string
{
    /** Contabilidad, al marcar «No tiene deuda». */
    case NoAdeudo = 'no_adeudo';

    /** Contabilidad, al marcar «Tiene deuda». */
    case Deuda = 'deuda';

    /** Coordinación Académica, para que Secretaría emita la constancia. */
    case Direccion = 'direccion';

    public function etiqueta(): string
    {
        return match ($this) {
            self::NoAdeudo => 'Informe de no adeudo',
            self::Deuda => 'Informe de deuda',
            self::Direccion => 'Informe para Dirección',
        };
    }

    public function codigoArea(): string
    {
        return match ($this) {
            self::NoAdeudo, self::Deuda => Area::CONTABILIDAD,
            self::Direccion => Ruta::INFORME,
        };
    }

    /** Con qué se nombra en el historial y en los documentos: el de deuda se titula «Informe de verificación de pagos». */
    public function titulo(): string
    {
        return $this === self::Deuda ? 'Informe de verificación de pagos' : $this->etiqueta();
    }
}
