<?php

namespace App\Models\Tramite;

use App\Models\UsuarioEstudiante;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** El enlace que se le envió a un estudiante para crear otra contraseña (App\Services\Tramite\ClaveOlvidada). De él solo se guarda la huella. */
class EnlaceClave extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'tramite_enlace_clave';

    protected $primaryKey = 'id_usuario_estudiante';

    protected $guarded = [];

    protected $casts = ['enviado_at' => 'datetime'];

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(UsuarioEstudiante::class, 'id_usuario_estudiante', 'id_usuario_estudiante');
    }
}
