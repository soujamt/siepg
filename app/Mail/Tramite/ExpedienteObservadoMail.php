<?php

namespace App\Mail\Tramite;

use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;

/** Avisa al estudiante qué observó un área y qué debe corregir. */
class ExpedienteObservadoMail extends CorreoTramite
{
    public function __construct(Expediente $expediente, protected Area $area, protected string $observacion)
    {
        parent::__construct($expediente);
    }

    protected function asunto(): string
    {
        return "Tu expediente {$this->expediente->codigo} fue observado";
    }

    protected function vista(): string
    {
        return 'observado';
    }

    protected function datos(): array
    {
        return [
            'area' => $this->area->nombre,
            'observacion' => $this->observacion,
            // Si Secretaría lo observó antes de recibirlo, ninguna área lo evaluó todavía
            'alRecibir' => $this->area->codigo === Area::SECRETARIA,
        ];
    }
}
