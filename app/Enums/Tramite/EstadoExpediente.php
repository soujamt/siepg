<?php

namespace App\Enums\Tramite;

/**
 * Estado de un expediente (tramite_expediente.estado).
 *
 * registrado → en_evaluacion → por_emitir → emitido → listo → entregado
 * observado sale de registrado (Secretaría al recibir) o de en_evaluacion (un área), y vuelve al subsanar.
 * anulado puede ocurrir en cualquier estado abierto.
 */
enum EstadoExpediente: string
{
    case Registrado = 'registrado';
    case EnEvaluacion = 'en_evaluacion';
    case Observado = 'observado';
    case PorEmitir = 'por_emitir';
    case Emitido = 'emitido';
    case Listo = 'listo';
    case Entregado = 'entregado';
    case Anulado = 'anulado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Registrado => 'Por recibir',
            self::EnEvaluacion => 'En evaluación',
            self::Observado => 'Observado',
            self::PorEmitir => 'Conforme, por emitir',
            self::Emitido => 'En firma',
            self::Listo => 'Lista para recoger',
            self::Entregado => 'Entregada',
            self::Anulado => 'Anulado',
        };
    }

    /** Color de Metronic para badges: badge-light-{color} */
    public function color(): string
    {
        return match ($this) {
            self::Registrado => 'info',
            self::EnEvaluacion => 'primary',
            self::Observado => 'danger',
            self::PorEmitir, self::Listo => 'success',
            self::Emitido => 'warning',
            self::Entregado, self::Anulado => 'secondary',
        };
    }

    /** Keenicons solid, para <x-tramite.icon> */
    public function icono(): string
    {
        return match ($this) {
            self::Registrado => 'time',
            self::EnEvaluacion => 'questionnaire-tablet',
            self::Observado => 'cross-circle',
            self::PorEmitir => 'check-circle',
            self::Emitido => 'pencil',
            self::Listo => 'package',
            self::Entregado => 'duble-check-circle',
            self::Anulado => 'minus-circle',
        };
    }

    /** Entregado y anulado ya no cambian. */
    public function esFinal(): bool
    {
        return in_array($this, [self::Entregado, self::Anulado], true);
    }

    /** @return list<self> */
    public static function abiertos(): array
    {
        return array_values(array_filter(self::cases(), fn (self $estado) => ! $estado->esFinal()));
    }
}
