<?php

namespace App\Models\Tramite;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Situación actual de un área sobre un expediente. El detalle de cada cambio queda en los movimientos.
 *
 * @property EstadoEvaluacion $estado
 */
class Evaluacion extends Model
{
    protected $table = 'tramite_evaluacion';

    protected $primaryKey = 'id_tramite_evaluacion';

    protected $fillable = [
        'id_tramite_expediente',
        'id_tramite_area',
        'estado',
        'observacion',
        'monto_deuda',
        'veces_observado',
        'id_usuario',
        'cargo',
        'evaluado_at',
    ];

    protected $attributes = [
        'estado' => 'pendiente',
        'veces_observado' => 0,
    ];

    protected $casts = [
        'estado' => EstadoEvaluacion::class,
        'veces_observado' => 'integer',
        'monto_deuda' => 'decimal:2',
        'evaluado_at' => 'datetime',
    ];

    public function expediente(): BelongsTo
    {
        return $this->belongsTo(Expediente::class, 'id_tramite_expediente', 'id_tramite_expediente');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'id_tramite_area', 'id_tramite_area');
    }

    /** Quien evaluó por última vez. */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }
}
