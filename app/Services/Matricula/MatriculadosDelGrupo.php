<?php

namespace App\Services\Matricula;

use App\Models\Matricula\Matricula;
use App\Models\MatriculaGestion;
use Illuminate\Support\Collection;

/** Alumnos matriculados de un grupo en un ciclo, para el reporte de pagos del director (pantalla y PDF). */
class MatriculadosDelGrupo
{
    /**
     * @param int|null $idGestion gestión de matrícula del ciclo; sin ella es el ciclo I
     */
    public static function lista(int $idProgramaProceso, int $idGrupo, ?int $idGestion, string $buscar = ''): Collection
    {
        // al ciclo I se entra como ingresante, por la gestión de matrícula o por reingreso: son los mismos alumnos del grupo
        $esCicloUno = !$idGestion || MatriculaGestion::find($idGestion)?->id_ciclo == 1;

        return Matricula::query()
            ->join('admitido', 'admitido.id_admitido', '=', 'tbl_matricula.id_admitido')
            ->join('persona', 'persona.id_persona', '=', 'admitido.id_persona')
            ->join('programa_proceso', 'programa_proceso.id_programa_proceso', '=', 'admitido.id_programa_proceso')
            ->join('programa_plan', 'programa_plan.id_programa_plan', '=', 'programa_proceso.id_programa_plan')
            ->join('programa', 'programa.id_programa', '=', 'programa_plan.id_programa')
            ->join('pago', 'pago.id_pago', '=', 'tbl_matricula.id_pago')
            ->where('programa_proceso.id_programa_proceso', $idProgramaProceso)
            ->where('tbl_matricula.estado', 1)
            ->when($esCicloUno, fn ($query) => $query->where('tbl_matricula.ciclo', 1), fn ($query) => $query->where('tbl_matricula.id_matricula_gestion', $idGestion))
            ->whereHas('cursos', fn ($query) => $query->where('id_programa_proceso_grupo', $idGrupo))
            ->where(function ($query) use ($buscar) {
                $query->where('persona.nombre_completo', 'like', '%' . $buscar . '%')
                    ->orWhere('persona.numero_documento', 'like', '%' . $buscar . '%')
                    ->orWhere('admitido.admitido_codigo', 'like', '%' . $buscar . '%');
            })
            ->orderBy('persona.nombre_completo', 'asc')
            ->orderBy('tbl_matricula.id_matricula', 'desc')
            ->get()
            ->unique('id_admitido') // cada alumno una sola vez, con su última matrícula del ciclo
            ->values();
    }
}
