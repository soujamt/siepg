<?php

namespace App\Models\Tramite;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Constancia emitida para un expediente, con su número por año (039-2026-EPG).
 * ruta_pdf es relativa al disco privado del módulo.
 */
class Constancia extends Model
{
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
}
