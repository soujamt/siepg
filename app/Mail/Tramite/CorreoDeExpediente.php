<?php

namespace App\Mail\Tramite;

use App\Models\Persona;
use App\Models\Tramite\Expediente;

/** Un aviso sobre una solicitud. Su botón abre el expediente; si no inició sesión, después de ingresar (AccesoEstudiante). */
abstract class CorreoDeExpediente extends CorreoTramite
{
    public function __construct(public Expediente $expediente)
    {
    }

    protected function persona(): ?Persona
    {
        return $this->expediente->persona;
    }

    /** "constancia de no adeudo" */
    protected function constancia(): string
    {
        return mb_strtolower($this->expediente->tipo->nombre);
    }

    protected function datos(): array
    {
        return [
            'constancia' => $this->constancia(),
            'enlace' => route('tramite.estudiante.expediente', $this->expediente),
        ];
    }
}
