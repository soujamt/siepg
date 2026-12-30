<?php

namespace App\Models\Tramite;

use App\Models\Programa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una cuenta que alguien está creando: lo que escribió, hasta que confirma su correo (App\Services\Tramite\RegistroDeCuenta). Mientras no lo
 * hace no existe en SIEPG ni ocupa su DNI o su correo, así que puede haber varios con los mismos.
 */
class Registro extends Model
{
    protected $table = 'tramite_registro';

    protected $primaryKey = 'id_tramite_registro';

    protected $guarded = [];

    protected $hidden = ['clave', 'verificacion'];

    protected $casts = [
        'anio' => 'integer',
        'intentos' => 'integer',
        'enviado_at' => 'datetime',
    ];

    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class, 'id_programa', 'id_programa');
    }
}
