<?php

namespace App\Models\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Constancia emitida para un expediente, con su número por año (039-2026-EPG).
 * ruta_pdf es relativa al disco privado del módulo.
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
        'ruta_pdf',
        'emitido_por',
    ];

    protected $casts = [
        'anio' => 'integer',
        'correlativo' => 'integer',
    ];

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
            'expediente.admitido.programa_proceso.programa_plan.programa',
        ]);
    }
}
