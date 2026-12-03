<?php

namespace App\Mail\Tramite;

/** Avisa al estudiante que su constancia está firmada y puede recogerla. */
class ConstanciaListaMail extends CorreoTramite
{
    protected function asunto(): string
    {
        return 'Tu '.mb_strtolower($this->expediente->tipo->nombre).' está lista para recoger';
    }

    protected function vista(): string
    {
        return 'lista';
    }

    protected function datos(): array
    {
        return [
            'numero' => $this->expediente->constancia?->numero,
        ];
    }
}
