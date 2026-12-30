<?php

namespace App\Enums\Tramite;

/**
 * Situación de un área sobre un expediente (tramite_evaluacion.estado).
 * con_deuda es solo de Contabilidad: encontró un saldo pendiente y espera el pago.
 */
enum EstadoEvaluacion: string
{
    case Pendiente = 'pendiente';
    case Conforme = 'conforme';
    case Observado = 'observado';
    case ConDeuda = 'con_deuda';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Conforme => 'Conforme',
            self::Observado => 'Observado',
            self::ConDeuda => 'Con deuda',
        };
    }

    /** Color de su badge (<x-tramite.estado>) */
    public function color(): string
    {
        return match ($this) {
            self::Pendiente => 'light',
            self::Conforme => 'success',
            self::Observado, self::ConDeuda => 'danger',
        };
    }

    /** Tabler, para <x-tramite.icon> */
    public function icono(): string
    {
        return match ($this) {
            self::Pendiente => 'hourglass-high',
            self::Conforme => 'circle-check',
            self::Observado => 'alert-circle',
            self::ConDeuda => 'cash',
        };
    }
}
