<?php

namespace App\Events\Tramite;

use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Un área (o Secretaría al recibir) observó el expediente: hay que avisar al estudiante para que corrija.
 * Se despacha después de confirmar la transacción.
 */
class ExpedienteObservado
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Expediente $expediente,
        public Area $area,
        public string $observacion,
    ) {
    }
}
