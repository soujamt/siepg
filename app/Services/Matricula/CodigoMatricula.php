<?php

namespace App\Services\Matricula;

use App\Models\Matricula\Matricula;
use Closure;
use Illuminate\Support\Facades\DB;

class CodigoMatricula
{
    private const SEGUNDOS_DE_ESPERA = 10;

    /**
     * Guarda una matrícula en su turno: si dos se crean a la vez, la segunda espera a la primera y no repite su código.
     * Bloquear la última fila no sirve, porque la base cancela una de las dos (deadlock).
     */
    public static function enTurno(Closure $guardar): mixed
    {
        $turno = DB::getDatabaseName() . '.matricula';
        DB::select('select get_lock(?, ?)', [$turno, self::SEGUNDOS_DE_ESPERA]);

        try {
            return DB::transaction($guardar);
        } finally {
            DB::select('select release_lock(?)', [$turno]);
        }
    }

    /** Código que sigue: M + año + correlativo de 5 dígitos. Llamar dentro de enTurno(). */
    public static function siguiente(): string
    {
        $ultimo = Matricula::orderBy('id_matricula', 'desc')->value('codigo');

        return 'M' . date('Y') . str_pad($ultimo ? (int) substr($ultimo, 5) + 1 : 1, 5, '0', STR_PAD_LEFT);
    }
}
