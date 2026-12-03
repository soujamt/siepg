<?php

namespace App\Mail\Tramite;

use App\Models\Tramite\Expediente;

/** Avisa al estudiante que su expediente fue anulado y por qué. */
class ExpedienteAnuladoMail extends CorreoTramite
{
    public function __construct(Expediente $expediente, protected string $motivo)
    {
        parent::__construct($expediente);
    }

    protected function asunto(): string
    {
        return "Tu expediente {$this->expediente->codigo} fue anulado";
    }

    protected function vista(): string
    {
        return 'anulado';
    }

    protected function datos(): array
    {
        return [
            'motivo' => $this->motivo,
        ];
    }
}
