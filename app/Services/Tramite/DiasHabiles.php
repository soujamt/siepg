<?php

namespace App\Services\Tramite;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Días hábiles entre dos fechas: sin sábados, domingos ni feriados nacionales del Perú (los fijos y Semana Santa).
 * Los días no laborables que el Gobierno agrega cada año, y los regionales, no cuentan como feriados aquí.
 */
final class DiasHabiles
{
    /** Feriados nacionales de fecha fija, mes-día. */
    private const FIJOS = [
        '01-01', // Año Nuevo
        '05-01', // Día del Trabajo
        '06-07', // Batalla de Arica y Día de la Bandera
        '06-29', // San Pedro y San Pablo
        '07-23', // Día de la Fuerza Aérea
        '07-28', // Fiestas Patrias
        '07-29',
        '08-06', // Batalla de Junín
        '08-30', // Santa Rosa de Lima
        '10-08', // Combate de Angamos
        '11-01', // Todos los Santos
        '12-08', // Inmaculada Concepción
        '12-09', // Batalla de Ayacucho
        '12-25', // Navidad
    ];

    /** Cuántos pasaron desde una fecha hasta otra, sin contar el primer día: de lunes a martes es 1. */
    public static function entre(CarbonInterface $desde, CarbonInterface $hasta): int
    {
        $dia = Carbon::parse($desde)->startOfDay();
        $fin = Carbon::parse($hasta)->startOfDay();
        $dias = 0;

        while ($dia->lt($fin)) {
            $dia->addDay();
            $dias += self::esHabil($dia) ? 1 : 0;
        }

        return $dias;
    }

    /** El último día desde el que ya pasaron tantos días hábiles: lo que llegó ese día, o antes, los lleva. */
    public static function hace(int $dias): Carbon
    {
        $dia = now()->startOfDay();

        while ($dias > 0) {
            $dias -= self::esHabil($dia) ? 1 : 0;
            $dia->subDay();
        }

        return Carbon::parse($dia);
    }

    public static function esHabil(CarbonInterface $dia): bool
    {
        return ! $dia->isWeekend() && ! self::esFeriado($dia);
    }

    private static function esFeriado(CarbonInterface $dia): bool
    {
        if (in_array($dia->format('m-d'), self::FIJOS, true)) {
            return true;
        }

        // Jueves y Viernes Santo: tres y dos días antes del Domingo de Pascua
        $pascua = self::pascua($dia->year);

        return in_array($dia->format('Y-m-d'), [$pascua->copy()->subDays(3)->format('Y-m-d'), $pascua->copy()->subDays(2)->format('Y-m-d')], true);
    }

    /** Domingo de Pascua, con el algoritmo gregoriano anónimo: así no hace falta la extensión calendar de PHP. */
    private static function pascua(int $anio): Carbon
    {
        $a = $anio % 19;
        $b = intdiv($anio, 100);
        $c = $anio % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $suma = $h + $l - 7 * $m + 114;

        return Carbon::create($anio, intdiv($suma, 31), $suma % 31 + 1);
    }
}
