<?php

namespace App\Models\Tramite;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Archivo adjunto a un expediente para un requisito. Al subsanar se crea una versión nueva
 * y la anterior queda con vigente = false. La ruta es relativa al disco privado del módulo.
 *
 * @property-read string $tamano_legible
 */
class Documento extends Model
{
    protected $table = 'tramite_documento';

    protected $primaryKey = 'id_tramite_documento';

    protected $fillable = [
        'id_tramite_expediente',
        'id_tramite_requisito',
        'version',
        'vigente',
        'nombre_original',
        'ruta',
        'mime',
        'tamano',
        'hash',
    ];

    protected $casts = [
        'version' => 'integer',
        'vigente' => 'boolean',
        'tamano' => 'integer',
    ];

    public function expediente(): BelongsTo
    {
        return $this->belongsTo(Expediente::class, 'id_tramite_expediente', 'id_tramite_expediente');
    }

    public function requisito(): BelongsTo
    {
        return $this->belongsTo(Requisito::class, 'id_tramite_requisito', 'id_tramite_requisito');
    }

    /** 850 KB o 1.2 MB, como lo muestra el componente de archivo. */
    protected function tamanoLegible(): Attribute
    {
        return Attribute::get(fn () => $this->tamano < 1024 * 1024
            ? max(1, (int) round($this->tamano / 1024)).' KB'
            : number_format($this->tamano / 1024 / 1024, 1).' MB');
    }
}
