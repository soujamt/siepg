<?php

namespace App\Events\Tramite;

use App\Models\Tramite\Expediente;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Contabilidad encontró un saldo pendiente: hay que avisar al estudiante para que pague y lo avise.
 * Se despacha después de confirmar la transacción.
 */
class ExpedienteConDeuda
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Expediente $expediente,
        public float $monto,
        public string $detalle,
    ) {
    }
}
