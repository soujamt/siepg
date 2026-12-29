<?php

namespace App\Services\Matricula;

use App\Models\Matricula\MatriculaCurso;
use App\Models\ProgramaProcesoGrupo;
use App\Models\Reingreso;

class CuposDeGrupo
{
    /**
     * Cupos libres de cada grupo de un proceso, contando a los alumnos que están llevando cursos en él y a los
     * reingresantes que ya lo tienen asignado aunque todavía no se matriculen.
     *
     * @return array<int, int> por id_programa_proceso_grupo
     */
    public static function libres(int $idProgramaProceso, ?int $exceptoAdmitido = null): array
    {
        $grupos = ProgramaProcesoGrupo::where('id_programa_proceso', $idProgramaProceso)->pluck('grupo_cantidad', 'id_programa_proceso_grupo');

        $matriculados = MatriculaCurso::query()
            ->join('tbl_matricula', 'tbl_matricula.id_matricula', 'tbl_matricula_curso.id_matricula')
            ->join('admitido', 'admitido.id_admitido', 'tbl_matricula.id_admitido')
            ->whereIn('tbl_matricula_curso.id_programa_proceso_grupo', $grupos->keys())
            ->where('tbl_matricula_curso.activo', 1)
            ->where('tbl_matricula.estado', 1)
            ->where('admitido.admitido_estado', 1)
            ->where('admitido.id_programa_proceso', $idProgramaProceso)
            ->distinct()
            ->toBase()
            ->get(['tbl_matricula_curso.id_programa_proceso_grupo', 'admitido.id_admitido']);

        $asignados = Reingreso::query()
            ->join('admitido', 'admitido.id_admitido', 'reingreso.id_admitido')
            ->whereIn('reingreso.id_programa_proceso_grupo', $grupos->keys())
            ->where('reingreso.reingreso_estado', 1)
            ->where('admitido.admitido_estado', 1)
            ->where('admitido.id_programa_proceso', $idProgramaProceso)
            ->whereRaw('reingreso.id_reingreso = (select max(r.id_reingreso) from reingreso r where r.id_admitido = reingreso.id_admitido and r.reingreso_estado = 1)')
            // si se le venció el plazo sin matricularse, deja libre su cupo
            ->where(fn ($query) => $query->whereNull('reingreso.reingreso_fecha_limite')->orWhere('reingreso.reingreso_fecha_limite', '>=', now()->toDateString()))
            ->toBase()
            ->get(['reingreso.id_programa_proceso_grupo', 'admitido.id_admitido']);

        $ocupados = $matriculados->concat($asignados)
            ->where('id_admitido', '!=', $exceptoAdmitido)
            ->groupBy('id_programa_proceso_grupo')
            ->map(fn ($alumnos) => $alumnos->unique('id_admitido')->count());

        return $grupos->map(fn ($cantidad, $id) => max(0, $cantidad - $ocupados->get($id, 0)))->all();
    }
}
