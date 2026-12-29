<?php

namespace App\Models\Matricula;

use App\Models\Admitido;
use App\Models\Matricula\MatriculaCurso;
use App\Models\MatriculaGestion;
use App\Models\Pago;
use App\Models\ProgramaProceso;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Matricula extends Model
{
    use HasFactory;

    protected $table = 'tbl_matricula';
    protected $primaryKey = 'id_matricula';
    protected $fillable = [
        'id_matricula',
        'id_matricula_gestion',
        'id_admitido',
        'ciclo',
        'codigo',
        'fecha_matricula',
        'creditos_disponibles',
        'id_pago',
        'estado'
    ];
    public $timestamps = false;
    protected $casts = [
        'fecha_matricula' => 'date'
    ];

    public function matriculaGestion()
    {
        return $this->belongsTo(MatriculaGestion::class, 'id_matricula_gestion', 'id_matricula_gestion');
    }

    public function admitido()
    {
        return $this->belongsTo(Admitido::class, 'id_admitido', 'id_admitido');
    }

    public function pago()
    {
        return $this->belongsTo(Pago::class, 'id_pago', 'id_pago');
    }

    public function cursos()
    {
        return $this->hasMany(MatriculaCurso::class, 'id_matricula', 'id_matricula');
    }

    /** Proceso en el que se hizo. El que reingresó pudo matricularse en procesos distintos. */
    public function proceso(): ProgramaProceso
    {
        $proceso = $this->admitido->id_programa_proceso_antiguo
            ? $this->cursos->first()?->programaProcesoGrupo?->programa_proceso
            : null;

        return $proceso ?? $this->admitido->programa_proceso;
    }
}
