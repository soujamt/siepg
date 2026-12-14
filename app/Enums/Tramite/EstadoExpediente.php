<?php

namespace App\Enums\Tramite;

/**
 * Estado de un expediente (tramite_expediente.estado). Sigue la ruta de App\Services\Tramite\Ruta:
 *
 * registrado → revision_academica → revision_pagos → en_informe → por_emitir → emitido → listo → entregado
 *
 * observado sale de registrado (Secretaría al recibir) o de revision_academica (Coordinación), y vuelve al
 * subsanar. con_deuda sale de revision_pagos (Contabilidad) y vuelve cuando el estudiante avisa que pagó.
 * anulado puede ocurrir en cualquier estado abierto.
 */
enum EstadoExpediente: string
{
    case Registrado = 'registrado';
    case RevisionAcademica = 'revision_academica';
    case Observado = 'observado';
    case RevisionPagos = 'revision_pagos';
    case ConDeuda = 'con_deuda';
    case EnInforme = 'en_informe';
    case PorEmitir = 'por_emitir';
    case Emitido = 'emitido';
    case Listo = 'listo';
    case Entregado = 'entregado';
    case Anulado = 'anulado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Registrado => 'Por recibir',
            self::RevisionAcademica => 'En revisión académica',
            self::Observado => 'Observado',
            self::RevisionPagos => 'En revisión de pagos',
            self::ConDeuda => 'Con deuda',
            self::EnInforme => 'En informe',
            self::PorEmitir => 'Por emitir',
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
            self::RevisionAcademica, self::RevisionPagos, self::EnInforme => 'primary',
            self::Observado, self::ConDeuda => 'danger',
            self::PorEmitir, self::Listo, self::Entregado => 'success',
            self::Emitido => 'warning',
            self::Anulado => 'secondary',
        };
    }

    /** Boxicons, para <x-tramite.icon> */
    public function icono(): string
    {
        return match ($this) {
            self::Registrado => 'hourglass',
            self::RevisionAcademica => 'file-search',
            self::Observado => 'x-circle',
            self::RevisionPagos => 'calculator',
            self::ConDeuda => 'wallet',
            self::EnInforme => 'file-detail',
            self::PorEmitir => 'check-circle',
            self::Emitido => 'pencil',
            self::Listo => 'package',
            self::Entregado => 'badge-check',
            self::Anulado => 'minus-circle',
        };
    }

    /** Entregado y anulado ya no cambian. */
    public function esFinal(): bool
    {
        return in_array($this, [self::Entregado, self::Anulado], true);
    }

    /** Esperan algo del estudiante: corregir lo observado o pagar su deuda. */
    public function esperaAlEstudiante(): bool
    {
        return in_array($this, [self::Observado, self::ConDeuda], true);
    }

    /** @return list<self> */
    public static function abiertos(): array
    {
        return array_values(array_filter(self::cases(), fn (self $estado) => ! $estado->esFinal()));
    }

    /**
     * Entre la recepción y el informe: lo tienen Coordinación, Contabilidad o el estudiante.
     *
     * @return list<self>
     */
    public static function enRevision(): array
    {
        return [self::RevisionAcademica, self::Observado, self::RevisionPagos, self::ConDeuda, self::EnInforme];
    }
}
