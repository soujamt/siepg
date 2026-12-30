<?php

namespace App\Models\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Enums\Tramite\SerieCorrelativo;
use App\Exceptions\Tramite\TramiteException;
use App\Models\Usuario;
use App\Services\Tramite\Estudios;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Constancia emitida para un expediente. Su número es la sigla del tipo y un correlativo del año que comparten
 * todas (CM810, CE815, CNA816), como lo llevaba la Oficina de Posgrado. En datos guarda lo que Secretaría tomó del
 * récord académico al generarla (PlantillaConstancia::A_MANO). ruta_pdf es relativa al disco privado del módulo.
 *
 * Su situación es el estado del expediente: en firma, lista para recoger, entregada o anulada
 * (un expediente se puede anular después de emitida su constancia; el número no se reutiliza).
 */
class Constancia extends Model
{
    /** Situación => estado del expediente. */
    public const SITUACIONES = [
        'firma' => EstadoExpediente::Emitido,
        'entregar' => EstadoExpediente::Listo,
        'entregadas' => EstadoExpediente::Entregado,
        'anuladas' => EstadoExpediente::Anulado,
    ];

    protected $table = 'tramite_constancia';

    protected $primaryKey = 'id_tramite_constancia';

    protected $fillable = [
        'id_tramite_expediente',
        'anio',
        'correlativo',
        'numero',
        'datos',
        'ruta_pdf',
        'emitido_por',
    ];

    protected $casts = [
        'anio' => 'integer',
        'correlativo' => 'integer',
        'datos' => 'array',
    ];

    /** El correlativo más alto que se puede fijar: con la sigla, el número cabe en la línea del título. */
    public const MAXIMO_NUMERO = 99999;

    /**
     * El correlativo que tocará a la siguiente constancia del año, saltando los que ya se usaron (por ejemplo, si
     * Administración fijó uno menor). Solo para mostrarlo: lo reserva FlujoExpediente::emitir.
     */
    public static function siguienteCorrelativo(?int $anio = null): int
    {
        $anio ??= (int) now()->year;
        $numero = (int) Correlativo::query()->where('serie', SerieCorrelativo::Constancia->value)->where('anio', $anio)->value('ultimo') + 1;

        while (self::correlativoUsado($anio, $numero)) {
            $numero++;
        }

        return $numero;
    }

    /** Con qué número sigue la siguiente constancia del año: para continuar la numeración que se llevaba en Word. */
    public static function fijarSiguiente(int $numero, ?int $anio = null): void
    {
        $anio ??= (int) now()->year;

        if ($numero < 1 || $numero > self::MAXIMO_NUMERO) {
            throw new TramiteException('El número debe ser un entero entre 1 y '.self::MAXIMO_NUMERO.'.');
        }

        if (self::correlativoUsado($anio, $numero)) {
            throw new TramiteException("El número {$numero} ya lo tiene otra constancia de este año. Elige uno libre.");
        }

        Correlativo::fijar(SerieCorrelativo::Constancia, $anio, $numero - 1);
    }

    public static function correlativoUsado(int $anio, int $numero): bool
    {
        return self::query()->where('anio', $anio)->where('correlativo', $numero)->exists();
    }

    public function expediente(): BelongsTo
    {
        return $this->belongsTo(Expediente::class, 'id_tramite_expediente', 'id_tramite_expediente');
    }

    public function emitidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'emitido_por', 'id_usuario');
    }

    public function scopeDelAnio(Builder $query, int $anio): void
    {
        $query->where('anio', $anio);
    }

    /** Una de SITUACIONES; cualquier otro valor no filtra. */
    public function scopeEnSituacion(Builder $query, ?string $situacion): void
    {
        $estado = self::SITUACIONES[$situacion] ?? null;

        if ($estado !== null) {
            $query->whereHas('expediente', fn (Builder $q) => $q->enEstado($estado));
        }
    }

    public function scopeDelTipo(Builder $query, ?int $idTipo): void
    {
        if ($idTipo) {
            $query->whereHas('expediente', fn (Builder $q) => $q->where('id_tramite_tipo', $idTipo));
        }
    }

    /** Busca por número de constancia, número de expediente, nombre o documento del estudiante. */
    public function scopeBuscar(Builder $query, ?string $texto): void
    {
        $texto = trim((string) $texto);

        if ($texto === '') {
            return;
        }

        $query->where(fn (Builder $q) => $q
            ->where('numero', 'like', "%{$texto}%")
            ->orWhereHas('expediente', fn (Builder $e) => $e->buscar($texto)));
    }

    /** Lo que muestran el listado y el Excel. */
    public function scopeConDetalle(Builder $query): void
    {
        $query->with([
            'emitidoPor.trabajador_tipo_trabajador.trabajador',
            'expediente.tipo',
            'expediente.persona',
            ...array_map(fn (string $relacion) => "expediente.{$relacion}", Estudios::USA),
        ]);
    }
}
