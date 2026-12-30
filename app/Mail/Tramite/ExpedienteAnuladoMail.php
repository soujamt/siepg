<?php

namespace App\Mail\Tramite;

use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use App\Services\Tramite\Texto;

/** Se anuló su solicitud: por qué y qué pasa con su pago. Lo firma la oficina que la anuló. */
class ExpedienteAnuladoMail extends CorreoDeExpediente
{
    public function __construct(Expediente $expediente, protected Area $area, protected string $motivo)
    {
        parent::__construct($expediente);
    }

    protected function asunto(): string
    {
        return "Anulamos tu solicitud de {$this->constancia()}";
    }

    protected function vista(): string
    {
        return 'anulado';
    }

    protected function firma(): string
    {
        return $this->area->oficina();
    }

    protected function datos(): array
    {
        return parent::datos() + [
            'motivo' => $this->motivo,
            'monto' => Texto::soles($this->expediente->pago?->pago_monto ?? $this->expediente->monto),
        ];
    }
}
