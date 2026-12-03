<?php

namespace App\Events\Tramite;

use App\Models\Tramite\Expediente;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * La constancia ya está firmada: hay que avisar al estudiante que puede recogerla.
 * Se despacha después de confirmar la transacción.
 */
class ConstanciaLista
{
    use Dispatchable, SerializesModels;

    public function __construct(public Expediente $expediente)
    {
    }
}
