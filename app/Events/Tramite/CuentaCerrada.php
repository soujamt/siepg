<?php

namespace App\Events\Tramite;

use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Secretaría cerró la cuenta que alguien había creado, y con ella se anuló su solicitud: hay que avisarle con el motivo. Es un solo correo,
 * aunque tuviera más de una solicitud. Se despacha después de confirmar la transacción.
 */
class CuentaCerrada
{
    use Dispatchable, SerializesModels;

    /** @param  list<string>  $anulados  los códigos de todos los expedientes que se anularon con ella */
    public function __construct(
        public Expediente $expediente,
        public Area $area,
        public string $motivo,
        public array $anulados,
    ) {
    }
}
