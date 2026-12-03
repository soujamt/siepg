<?php

namespace App\Exceptions\Tramite;

use RuntimeException;

/**
 * Regla del trámite que no se cumple: permiso, estado del expediente, pago o archivo inválido.
 * El mensaje está pensado para mostrarse tal cual al usuario (por ejemplo en un toast).
 */
class TramiteException extends RuntimeException
{
}
