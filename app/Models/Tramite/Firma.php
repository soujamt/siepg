<?php

namespace App\Models\Tramite;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Firma escaneada de una persona, para los informes del área de la que es responsable (Area::responsable).
 * Es opcional: sin ella, los informes se firman a mano. La imagen es un PNG sin fondo en el disco privado
 * "tramite" (App\Services\Tramite\FirmaImagen) y solo la ven Administración y el sistema al generar los informes.
 */
class Firma extends Model
{
    protected $table = 'tramite_firma';

    protected $primaryKey = 'id_tramite_firma';

    protected $fillable = [
        'id_usuario',
        'ruta',
        'ancho',
        'alto',
        'tamano',
        'cargado_por',
    ];

    protected $casts = [
        'ancho' => 'integer',
        'alto' => 'integer',
        'tamano' => 'integer',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    public function cargadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'cargado_por', 'id_usuario');
    }
}
