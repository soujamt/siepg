<?php

namespace App\Events\Tramite;

use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Secretaría o un administrador anuló el expediente: hay que avisar al estudiante con el motivo y qué área lo anuló.
 * Se despacha después de confirmar la transacción.
 */
class ExpedienteAnulado
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Expediente $expediente,
        public Area $area,
        public string $motivo,
    ) {
    }
}
