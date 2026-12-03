<?php

namespace App\Services\Tramite;

/**
 * Formato de los textos que vienen de SIEPG, que los guarda en mayúsculas.
 */
class Texto
{
    /**
     * "ANA MARÍA DE LOS RÍOS" → "Ana María de los Ríos". Las partículas van en minúscula salvo al inicio.
     * Vacío si no hay texto.
     */
    public static function titulo(?string $texto): string
    {
        $titulo = mb_convert_case(mb_strtolower(trim((string) $texto)), MB_CASE_TITLE);

        return preg_replace_callback('/(?<=\s)(De|Del|La|Las|Los|Y|E|En)(?=\s)/u', fn ($m) => mb_strtolower($m[1]), $titulo);
    }
}
