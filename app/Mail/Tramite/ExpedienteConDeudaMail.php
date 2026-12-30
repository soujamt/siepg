<?php

namespace App\Mail\Tramite;

use App\Services\Tramite\Contacto;
use App\Services\Tramite\Saldo;

/** Contabilidad encontró un saldo: de qué ciclos es y cómo sigue su trámite. */
class ExpedienteConDeudaMail extends CorreoDeExpediente
{
    protected function asunto(): string
    {
        return "Tu {$this->constancia()} espera un pago pendiente";
    }

    protected function vista(): string
    {
        return 'con-deuda';
    }

    protected function firma(): string
    {
        return 'Contabilidad';
    }

    protected function escribir(): string
    {
        return Contacto::CONTABILIDAD;
    }

    protected function datos(): array
    {
        return parent::datos() + ['saldo' => Saldo::de($this->expediente->loadMissing('informes', 'evaluaciones.area'))];
    }
}
