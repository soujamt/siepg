<?php

namespace App\Models;

use App\Models\Tramite\Area;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Usuario extends Authenticatable
{
    use HasFactory;
    use SoftDeletes;

    protected $primaryKey = 'id_usuario';
    protected $table = 'usuario';
    protected $fillable = [
        'id_usuario',
        'usuario_nombre',
        'usuario_correo',
        'usuario_password',
        'id_trabajador_tipo_trabajador',
        'usuario_estado',
    ];

    // Trabajador Tipo Trabajador
    public function trabajador_tipo_trabajador(){
        return $this->belongsTo(TrabajadorTipoTrabajador::class,
        'id_trabajador_tipo_trabajador','id_trabajador_tipo_trabajador');
    }

    // usuario evaluaciones
    public function usuario_evaluaciones(){
        return $this->hasMany(UsuarioEvaluacion::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Ruta de inicio del usuario segun su tipo de trabajador (y su area, si es administrativo), o null si
     * no tiene vista. La usan el login al entrar y AuthUsuarioRedirectSesion si ya tiene la sesion abierta.
     */
    public function rutaInicio(): ?string
    {
        $tra_tipo_tra = $this->trabajador_tipo_trabajador;

        if (!$tra_tipo_tra) {
            return null;
        }

        if ($tra_tipo_tra->id_tipo_trabajador == 1) {
            return 'docente.inicio';
        }

        if ($tra_tipo_tra->id_tipo_trabajador == 2) {
            return 'coordinador.inicio';
        }

        if ($tra_tipo_tra->id_tipo_trabajador != 3) {
            return null;
        }

        // administrativo: depende de su area
        $administrativo = Administrativo::where('id_trabajador', $tra_tipo_tra->id_trabajador)->first();
        $id_area = $administrativo?->area_administrativo?->id_area_administrativo;

        if ($id_area == 3) {
            return 'administrador.dashboard'; // area de TI
        }
        if ($id_area == 1) {
            return 'contable.inicio'; // area de contabilidad
        }
        if ($id_area == 9) {
            return 'record.inicio'; // area de record academico
        }
        if (Area::query()->delUsuario($this)->exists()) {
            return 'tramite.personal.inicio'; // un area del tramite documentario (por ejemplo, Secretaria Academica)
        }

        return null;
    }

    // protected static function boot() {
    //     parent::boot();

    //     static::creating(function ($model) {
    //         $model->created_by = auth()->id();
    //     });

    //     static::updating(function ($model) {
    //         $model->updated_by = auth()->id();
    //     });

    //     static::deleting(function ($model) {
    //         $model->deleted_by = auth()->id();
    //         $model->save();
    //     });
    // }
}
