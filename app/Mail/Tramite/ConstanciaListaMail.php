<?php

namespace App\Mail\Tramite;

/** Su constancia está firmada: dónde recogerla y qué llevar. */
class ConstanciaListaMail extends CorreoDeExpediente
{
    protected function asunto(): string
    {
        return "Tu {$this->constancia()} está lista para recoger";
    }

    protected function vista(): string
    {
        return 'lista';
    }

    protected function firma(): string
    {
        return 'Secretaría Académica';
    }
}
