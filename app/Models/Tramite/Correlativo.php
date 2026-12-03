<?php

namespace App\Models\Tramite;

use App\Enums\Tramite\SerieCorrelativo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Último número usado por serie y año. La clave es (serie, anio), así que se lee y escribe
 * con los métodos estáticos y no con save().
 */
class Correlativo extends Model
{
    protected $table = 'tramite_correlativo';

    protected $primaryKey = null;

    public $incrementing = false;

    protected $fillable = [
        'serie',
        'anio',
        'ultimo',
    ];

    protected $casts = [
        'serie' => SerieCorrelativo::class,
        'anio' => 'integer',
        'ultimo' => 'integer',
    ];

    /**
     * Reserva y devuelve el siguiente número de la serie en el año.
     *
     * El UPDATE toma el bloqueo exclusivo de la fila de una vez y lo mantiene hasta que termine la transacción:
     * las solicitudes simultáneas esperan su turno y nunca reciben el mismo número. (Leer con FOR UPDATE después
     * de un INSERT IGNORE provocaba deadlocks: ambas tomaban un bloqueo compartido y luego pedían el exclusivo.)
     *
     * Llamarlo dentro de la transacción que guarda el expediente o la constancia: si esa falla, el número
     * se devuelve. Esa transacción debe reintentarse ante un deadlock, con DB::transaction($fn, 3), por el
     * caso raro de dos solicitudes que crean a la vez la fila del año.
     */
    public static function siguiente(SerieCorrelativo $serie, ?int $anio = null): int
    {
        $anio ??= (int) now()->year;
        $fila = fn () => DB::table('tramite_correlativo')->where('serie', $serie->value)->where('anio', $anio);

        return DB::transaction(function () use ($serie, $anio, $fila) {
            $actualizadas = $fila()->increment('ultimo', 1, ['updated_at' => now()]);

            // Primer número de la serie en el año
            if ($actualizadas === 0) {
                DB::table('tramite_correlativo')->upsert(
                    [['serie' => $serie->value, 'anio' => $anio, 'ultimo' => 1, 'created_at' => now(), 'updated_at' => now()]],
                    ['serie', 'anio'],
                    ['ultimo' => DB::raw('ultimo + 1'), 'updated_at'],
                );
            }

            // La transacción ve su propio cambio, y nadie más puede cambiar la fila hasta que termine
            return (int) $fila()->value('ultimo');
        });
    }

    /** Fija el último número usado, para continuar una numeración que se llevaba a mano. */
    public static function fijar(SerieCorrelativo $serie, int $anio, int $ultimo): void
    {
        DB::table('tramite_correlativo')->upsert(
            [['serie' => $serie->value, 'anio' => $anio, 'ultimo' => $ultimo, 'created_at' => now(), 'updated_at' => now()]],
            ['serie', 'anio'],
            ['ultimo', 'updated_at'],
        );
    }
}
