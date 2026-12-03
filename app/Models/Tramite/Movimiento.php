<?php

namespace App\Models\Tramite;

use App\Enums\Tramite\AccionMovimiento;
use App\Enums\Tramite\EstadoExpediente;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Paso del historial de un expediente. Solo se crean; nunca se editan ni se borran desde la aplicación.
 * actor guarda el nombre de quien actuó tal como era ese día.
 *
 * @property AccionMovimiento $accion
 */
class Movimiento extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'tramite_movimiento';

    protected $primaryKey = 'id_tramite_movimiento';

    protected $fillable = [
        'id_tramite_expediente',
        'accion',
        'estado_anterior',
        'estado_nuevo',
        'id_tramite_area',
        'descripcion',
        'id_usuario',
        'id_usuario_estudiante',
        'actor',
    ];

    protected $casts = [
        'accion' => AccionMovimiento::class,
        'estado_anterior' => EstadoExpediente::class,
        'estado_nuevo' => EstadoExpediente::class,
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('El historial del expediente no se edita.'));
        static::deleting(fn () => throw new LogicException('El historial del expediente no se borra.'));
    }

    public function expediente(): BelongsTo
    {
        return $this->belongsTo(Expediente::class, 'id_tramite_expediente', 'id_tramite_expediente');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'id_tramite_area', 'id_tramite_area');
    }

    /** Personal que hizo la acción. */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /** Estudiante que hizo la acción (registrar, subsanar). */
    public function usuarioEstudiante(): BelongsTo
    {
        return $this->belongsTo(UsuarioEstudiante::class, 'id_usuario_estudiante', 'id_usuario_estudiante');
    }
}
