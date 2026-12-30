<?php

namespace App\Models\Tramite;

use App\Models\Persona;
use App\Models\Programa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un programa que alguien dice haber llevado en la Escuela y que SIEPG no tiene entre sus admitidos: el que puso al crear su cuenta o
 * uno que agregó después, para pedir la constancia de ese. Secretaría lo comprueba con el récord en la primera solicitud.
 */
class ProgramaDeclarado extends Model
{
    protected $table = 'tramite_programa_declarado';

    protected $primaryKey = 'id_tramite_programa_declarado';

    protected $fillable = [
        'id_persona',
        'id_programa',
        'programa_escrito',
        'anio',
        'codigo',
        'id_codigo_estudiante',
        'cuenta_nueva',
        'declarado',
        'corregido_at',
        'corregido_por',
        'comprobado_at',
        'comprobado_por',
        'cerrado_at',
        'cerrado_por',
        'motivo_cierre',
    ];

    protected $casts = [
        'anio' => 'integer',
        'cuenta_nueva' => 'boolean',
        'declarado' => 'array',
        'corregido_at' => 'datetime',
        'comprobado_at' => 'datetime',
        'cerrado_at' => 'datetime',
    ];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'id_persona', 'id_persona');
    }

    /** Null mientras sea uno que escribió porque no estaba en la lista (programa_escrito). */
    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class, 'id_programa', 'id_programa');
    }

    /** Los que todavía sirven para pedir una constancia: no los de una cuenta que se cerró. */
    public function scopeVigentes(Builder $query): void
    {
        $query->whereNull('cerrado_at');
    }
}
