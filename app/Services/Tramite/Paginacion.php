<?php

namespace App\Services\Tramite;

/**
 * Filas por página de las listas del módulo: 10 por defecto, y el usuario puede elegir otra opción
 * con x-tramite.paginacion. Lo usan el trait App\Http\Livewire\Tramite\ConPaginacion y las páginas sin Livewire.
 */
class Paginacion
{
    public const POR_DEFECTO = 10;

    public const OPCIONES = [10, 25, 50, 100];

    /** Un valor que no está entre las opciones (por ejemplo, escrito a mano en la URL) vuelve al de por defecto. */
    public static function valida(mixed $valor): int
    {
        $valor = (int) $valor;

        return in_array($valor, self::OPCIONES, true) ? $valor : self::POR_DEFECTO;
    }
}
