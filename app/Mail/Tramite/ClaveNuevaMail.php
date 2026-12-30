<?php

namespace App\Mail\Tramite;

use App\Models\Persona;

/** El enlace para crear otra contraseña de la Plataforma del Estudiante (App\Services\Tramite\ClaveOlvidada). */
class ClaveNuevaMail extends CorreoTramite
{
    public function __construct(protected ?Persona $destinatario, protected string $enlace)
    {
    }

    protected function asunto(): string
    {
        return 'Crea una contraseña nueva para tu cuenta';
    }

    protected function titulo(): string
    {
        return 'Crea una contraseña nueva';
    }

    protected function vista(): string
    {
        return 'clave';
    }

    protected function persona(): ?Persona
    {
        return $this->destinatario;
    }

    protected function firma(): string
    {
        return 'Trámites y constancias';
    }

    protected function datos(): array
    {
        return ['enlace' => $this->enlace];
    }
}
