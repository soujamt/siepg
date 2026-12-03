<?php

namespace App\Enums\Tramite;

/**
 * Situación de un área sobre un expediente (tramite_evaluacion.estado).
 */
enum EstadoEvaluacion: string
{
    case Pendiente = 'pendiente';
    case Conforme = 'conforme';
    case Observado = 'observado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Conforme => 'Conforme',
            self::Observado => 'Observado',
        };
    }

    /** Color de Metronic para badges: badge-light-{color} */
    public function color(): string
    {
        return match ($this) {
            self::Pendiente => 'warning',
            self::Conforme => 'success',
            self::Observado => 'danger',
        };
    }

    /** Boxicons, para <x-tramite.icon> */
    public function icono(): string
    {
        return match ($this) {
            self::Pendiente => 'hourglass',
            self::Conforme => 'check-circle',
            self::Observado => 'x-circle',
        };
    }
}
