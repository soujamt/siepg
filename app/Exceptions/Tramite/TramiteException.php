<?php

namespace App\Exceptions\Tramite;

use RuntimeException;

/**
 * Regla del trámite que no se cumple: permiso, estado del expediente, pago o archivo inválido.
 * El mensaje está pensado para mostrarse tal cual al usuario. Si es de un dato del formulario ($campo), va junto a ese dato.
 */
class TramiteException extends RuntimeException
{
    public function __construct(string $mensaje = '', public readonly ?string $campo = null)
    {
        parent::__construct($mensaje);
    }
}
