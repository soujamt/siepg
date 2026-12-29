<?php

namespace App\Services\Reingreso;

use App\Models\Admitido;
use App\Models\Matricula\Matricula;
use App\Models\Matricula\MatriculaCurso;
use App\Models\ProgramaProceso;
use App\Models\ProgramaProcesoGrupo;
use App\Models\Reingreso;
use App\Models\Retiro;
use App\Services\Matricula\CodigoMatricula;
use App\Services\Matricula\CuposDeGrupo;
use DomainException;
use Illuminate\Support\Collection;

/** Registra un reingreso individual: pasa al alumno al proceso y grupo elegidos y guarda sus notas convalidadas. */
class RegistroReingreso
{
    /** Mismo programa en ese proceso, aunque sea de otra modalidad (cada modalidad tiene su propio programa). */
    public static function procesosDestino(Admitido $admitido, int $idPlan): Collection
    {
        $programa = $admitido->programa_proceso->programa_plan->programa;

        return ProgramaProceso::query()
            ->with('admision', 'programa_plan.programa.modalidad')
            ->join('admision', 'admision.id_admision', 'programa_proceso.id_admision')
            ->join('programa_plan', 'programa_plan.id_programa_plan', 'programa_proceso.id_programa_plan')
            ->join('programa', 'programa.id_programa', 'programa_plan.id_programa')
            ->where('programa_plan.id_plan', $idPlan)
            ->where('programa.programa_tipo', $programa->programa_tipo)
            ->where('programa.programa_iniciales', $programa->programa_iniciales)
            ->where('programa.programa', $programa->programa)
            ->where('programa.subprograma', $programa->subprograma)
            ->where('programa.mencion', $programa->mencion)
            ->orderBy('admision.admision')
            ->orderBy('programa.id_modalidad')
            ->select('programa_proceso.*')
            ->get();
    }

    /**
     * @param array<int, array{nota: float, nsp: bool, periodo: ?string, fecha: ?string}> $notas por id_curso_programa_plan
     */
    public static function guardar(Admitido $admitido, ProgramaProceso $proceso, int $idGrupo, array $notas, string $resolucion, ?string $urlResolucion, ?string $fechaLimite): Reingreso
    {
        return CodigoMatricula::enTurno(function () use ($admitido, $proceso, $idGrupo, $notas, $resolucion, $urlResolucion, $fechaLimite) {
            $admitido = Admitido::whereKey($admitido->id_admitido)->lockForUpdate()->first();
            if ($admitido->admitido_estado != 2) {
                throw new DomainException('El estudiante ya no está retirado: su reingreso ya fue registrado.');
            }

            $grupo = ProgramaProcesoGrupo::where('id_programa_proceso', $proceso->id_programa_proceso)->lockForUpdate()->find($idGrupo)
                ?? throw new DomainException('El grupo no es del proceso elegido.');
            if (CuposDeGrupo::libres($proceso->id_programa_proceso, $admitido->id_admitido)[$idGrupo] <= 0) {
                throw new DomainException('El GRUPO ' . $grupo->grupo_detalle . ' ya no tiene cupos.');
            }

            $avance = new AvanceCiclos($admitido->id_admitido, $proceso, $notas);

            $reingreso = new Reingreso();
            $reingreso->reingreso_codigo = 'R' . now()->format('YmdHis') . 'I';
            $reingreso->id_admitido = $admitido->id_admitido;
            $reingreso->id_programa_proceso = $proceso->id_programa_proceso;
            $reingreso->id_programa_proceso_antiguo = $admitido->id_programa_proceso;
            $reingreso->id_programa_proceso_grupo = $idGrupo;
            $reingreso->id_tipo_reingreso = 1; // Individual
            $reingreso->reingreso_resolucion = $resolucion;
            $reingreso->reingreso_resolucion_url = $urlResolucion;
            $reingreso->reingreso_fecha_creacion = now()->format('Y-m-d H:i:s');
            $reingreso->reingreso_fecha_limite = $avance->completo(1) ? null : $fechaLimite;
            $reingreso->reingreso_estado = 1;
            $reingreso->save();

            self::dejarProcesoAnterior($admitido, $proceso, $idGrupo, array_keys($notas));

            $admitido->id_programa_proceso_antiguo = $admitido->id_programa_proceso;
            $admitido->id_programa_proceso = $proceso->id_programa_proceso;
            $admitido->admitido_estado = 1; // 1 = admitido normal | 2 = retirado | 0 = desactivado
            $admitido->ingresante = 0; // si nunca se matriculó, ya no va por la matrícula de ingresantes
            $admitido->save();

            $retiro = Retiro::where('id_admitido', $admitido->id_admitido)->orderBy('id_retiro', 'desc')->first();
            if ($retiro) {
                $retiro->retiro_estado = 0;
                $retiro->save();
            }

            if ($notas) {
                self::guardarNotas($reingreso, $notas, $avance->ciclosCompletos());
            }

            return $reingreso;
        });
    }

    /** Sus cursos anteriores salen de la lista del docente. Si vuelve al mismo proceso sigue con los que estaba llevando. */
    private static function dejarProcesoAnterior(Admitido $admitido, ProgramaProceso $proceso, int $idGrupo, array $cursosConNota): void
    {
        $activos = MatriculaCurso::query()
            ->whereHas('matricula', fn ($query) => $query->where('id_admitido', $admitido->id_admitido))
            ->where('activo', 1);

        if ($admitido->id_programa_proceso != $proceso->id_programa_proceso) {
            $activos->update(['activo' => 0]);
            return;
        }

        $llevando = $activos->where('estado', 1);
        (clone $llevando)->whereIn('id_curso_programa_plan', $cursosConNota)->update(['activo' => 0]);
        $llevando->update(['id_programa_proceso_grupo' => $idGrupo]);
    }

    /** Las notas convalidadas van en una matrícula sin pago, con el número de ciclos que ya tiene completos. */
    private static function guardarNotas(Reingreso $reingreso, array $notas, int $ciclosCompletos): void
    {
        $matricula = new Matricula();
        $matricula->id_matricula_gestion = null;
        $matricula->id_admitido = $reingreso->id_admitido;
        $matricula->ciclo = $ciclosCompletos;
        $matricula->codigo = CodigoMatricula::siguiente();
        $matricula->fecha_matricula = now()->toDateString();
        $matricula->id_pago = null;
        $matricula->save();

        $admision = $reingreso->programa_proceso->admision;

        foreach ($notas as $idCurso => $nota) {
            $matriculaCurso = new MatriculaCurso();
            $matriculaCurso->id_matricula = $matricula->id_matricula;
            $matriculaCurso->id_curso_programa_plan = $idCurso;
            $matriculaCurso->id_programa_proceso_grupo = $reingreso->id_programa_proceso_grupo;
            $matriculaCurso->id_docente = null;
            $matriculaCurso->periodo = $nota['periodo'] ?: $admision->admision_año . ' - ' . $admision->admision_convocatoria;
            $matriculaCurso->nota_promedio_final = $nota['nsp'] ? 0 : $nota['nota'];
            $matriculaCurso->fecha_ingreso_nota = $nota['fecha'] ?: now()->toDateString();
            $matriculaCurso->estado = match (true) { // 0 = desaprobado | 2 = aprobado | 3 = NSP
                $nota['nsp'] => 3,
                $nota['nota'] >= AvanceCiclos::NOTA_APROBATORIA => 2,
                default => 0,
            };
            $matriculaCurso->activo = 0;
            $matriculaCurso->save();
        }
    }
}
