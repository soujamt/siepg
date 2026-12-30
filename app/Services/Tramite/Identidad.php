<?php

namespace App\Services\Tramite;

use App\Models\Persona;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/** El documento con que se identifica una persona (tipo_documento de SIEPG). Casi todas tienen DNI. */
final class Identidad
{
    public const DNI = 1;

    public const CARNE = 2;

    public const PASAPORTE = 4;

    /** Lo que puede llevar un nombre o un apellido. */
    public const LETRAS = "/^[\\p{L}\\p{M}\\s'’.\\-]+$/u";

    private const NOMBRES = [self::DNI => 'DNI', self::CARNE => 'Carné de extranjería', self::PASAPORTE => 'Pasaporte'];

    /** Con cuántos números se escribe cada uno en SIEPG: el carné, con los ceros del comienzo. */
    private const LARGOS = [self::DNI => 8, self::CARNE => 9];

    /** "DNI"; «Documento» si es otro de los que tiene SIEPG. */
    public static function tipo(?Persona $persona): string
    {
        return self::NOMBRES[(int) ($persona?->id_tipo_documento ?? self::DNI)] ?? 'Documento';
    }

    /** "tu DNI", "tu carné de extranjería": lo que tiene que llevar para recoger su constancia. */
    public static function tu(?Persona $persona): string
    {
        return 'tu '.self::nombre($persona);
    }

    /** "DNI" o "carné de extranjería": en medio de una frase. */
    public static function nombre(?Persona $persona): string
    {
        $tipo = self::tipo($persona);

        return $tipo === self::NOMBRES[self::DNI] ? $tipo : mb_strtolower($tipo);
    }

    /** "DNI 12345678": para decirlo en una frase. */
    public static function de(?Persona $persona): string
    {
        return self::tipo($persona).' '.self::numero($persona);
    }

    /** El número, sin la marca que le queda al de una cuenta cerrada (libre). */
    public static function numero(?Persona $persona): string
    {
        return trim(Str::before((string) $persona?->numero_documento, ' ('));
    }

    /** Qué tiene mal un número recién escrito, para decirlo en su campo. Null si está bien. */
    public static function problema(int $tipo, string $numero): ?string
    {
        $largo = self::LARGOS[$tipo] ?? null;
        $diferencia = $largo === null ? 0 : $largo - strlen($numero);
        $cuantos = abs($diferencia) === 1 ? 'un número' : Texto::numero(abs($diferencia)).' números';
        $son = $tipo === self::CARNE ? 'son 9, con los ceros del comienzo' : 'el DNI tiene 8';

        return match (true) {
            $numero === '' => $tipo === self::CARNE ? 'Escribe tu carné.' : 'Escribe tu DNI.',
            ! ctype_digit($numero) => 'Solo lleva números.',
            $diferencia > 0 => ($diferencia === 1 ? 'Le falta ' : 'Le faltan ')."{$cuantos}: {$son}.",
            $diferencia < 0 => ($diferencia === -1 ? 'Le sobra ' : 'Le sobran ')."{$cuantos}: {$son}.",
            default => null,
        };
    }

    /**
     * "41000012 (cuenta cerrada 23/12/2026)": al cerrar una cuenta, su número queda así en la ficha para que su titular pueda crear la suya.
     * SIEPG busca a las personas por el número exacto, y en sus listas se lee qué pasó.
     */
    public static function libre(string $numero, CarbonInterface $cuando): string
    {
        return "{$numero} (cuenta cerrada {$cuando->format('d/m/Y')})";
    }
}
