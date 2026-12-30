<?php

namespace App\Mail\Tramite;

use App\Models\Persona;

/** El código con el que confirma su correo quien está creando su cuenta (App\Services\Tramite\RegistroDeCuenta). Va también en el asunto. */
class CodigoDeRegistroMail extends CorreoTramite
{
    public function __construct(protected string $nombres, protected string $codigo)
    {
    }

    protected function asunto(): string
    {
        return "{$this->legible()} es el código para crear tu cuenta";
    }

    protected function titulo(): string
    {
        return 'Confirma tu correo';
    }

    protected function vista(): string
    {
        return 'codigo';
    }

    protected function persona(): ?Persona
    {
        return new Persona(['nombre' => $this->nombres]);
    }

    protected function firma(): string
    {
        return 'Trámites y constancias';
    }

    protected function datos(): array
    {
        return ['codigo' => $this->legible()];
    }

    /** "482 016" */
    private function legible(): string
    {
        return implode(' ', str_split($this->codigo, 3));
    }
}
