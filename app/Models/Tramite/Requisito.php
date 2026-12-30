<?php

namespace App\Models\Tramite;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Documento que el estudiante adjunta (solicitud simple, récord académico...).
 */
class Requisito extends Model
{
    protected $table = 'tramite_requisito';

    protected $primaryKey = 'id_tramite_requisito';

    protected $fillable = [
        'codigo',
        'nombre',
        'descripcion',
        'tamano_max_kb',
        'activo',
    ];

    protected $casts = [
        'tamano_max_kb' => 'integer',
        'activo' => 'boolean',
    ];

    /** Lo más que puede pesar el archivo, en bytes. */
    public function maximoEnBytes(): int
    {
        return ($this->tamano_max_kb ?: 5120) * 1024;
    }

    public function tipos(): BelongsToMany
    {
        return $this->belongsToMany(Tipo::class, 'tramite_tipo_requisito', 'id_tramite_requisito', 'id_tramite_tipo')
            ->withPivot('orden');
    }

    public function scopeActivos(Builder $query): void
    {
        $query->where('activo', true);
    }
}
