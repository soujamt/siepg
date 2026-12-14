<?php

namespace App\Mail\Tramite;

use App\Models\Tramite\Expediente;

/** Avisa al estudiante el saldo que encontró Contabilidad y cómo seguir con su trámite. */
class ExpedienteConDeudaMail extends CorreoTramite
{
    public function __construct(Expediente $expediente, protected float $monto, protected string $detalle)
    {
        parent::__construct($expediente);
    }

    protected function asunto(): string
    {
        return "Tu expediente {$this->expediente->codigo} tiene un saldo pendiente";
    }

    protected function vista(): string
    {
        return 'con-deuda';
    }

    protected function datos(): array
    {
        return [
            'monto' => 'S/ '.number_format($this->monto, 2),
            'detalle' => $this->detalle,
        ];
    }
}
