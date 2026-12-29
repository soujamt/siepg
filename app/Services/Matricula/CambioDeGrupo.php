<?php

namespace App\Services\Matricula;

use App\Models\Admitido;
use App\Models\Matricula\Matricula;
use App\Models\Matricula\MatriculaCurso;
use App\Models\ProgramaProcesoGrupo;
use App\Services\Reingreso\MatriculaReingreso;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cambia de grupo a un alumno: pasa a la lista del docente del grupo nuevo y sus pagos no se tocan.
 * Si reingresó y todavía no se matricula, cambia el grupo en el que se va a matricular.
 */
class CambioDeGrupo
{
    private ?Matricula $matricula;
    private ?Matricula $convalidada;
    private ?MatriculaReingreso $reingreso;

    public function __construct(public readonly Admitido $admitido)
    {
        $matriculas = Matricula::query()
            ->with('cursos.programaProcesoGrupo', 'cursos.cursoProgramaPlan.curso')
            ->where('id_admitido', $admitido->id_admitido)
            ->where('estado', 1)
            ->orderBy('id_matricula', 'desc')
            ->get();

        $this->reingreso = MatriculaReingreso::de($admitido);
        $this->matricula = $matriculas->first(fn ($matricula) => $matricula->id_pago
            && $matricula->cursos->contains(fn ($curso) => $curso->programaProcesoGrupo->id_programa_proceso == $admitido->id_programa_proceso));
        // la de las notas convalidadas, si es la última: de ella sale el grupo de su siguiente matrícula
        $this->convalidada = $matriculas->first()?->id_pago ? null : $matriculas->first();
    }

    /** Tiene un grupo que se pueda cambiar. */
    public function aplica(): bool
    {
        return $this->grupo() !== null;
    }

    public function grupo(): ?ProgramaProcesoGrupo
    {
        return $this->reingreso?->reingreso->programa_proceso_grupo
            ?? ($this->matricula ?? $this->convalidada)?->cursos->first()?->programaProcesoGrupo;
    }

    /** Cursos que está llevando y que pasan al grupo nuevo. */
    public function cursos(): Collection
    {
        return $this->filas()->map(fn ($fila) => $fila->cursoProgramaPlan->curso->curso_nombre)->values();
    }

    /** Grupos de su proceso con los cupos libres de cada uno. */
    public function opciones(): Collection
    {
        $libres = CuposDeGrupo::libres($this->admitido->id_programa_proceso, $this->admitido->id_admitido);

        return ProgramaProcesoGrupo::where('id_programa_proceso', $this->admitido->id_programa_proceso)
            ->orderBy('grupo_detalle')
            ->get()
            ->each(fn ($grupo) => $grupo->cupos = $libres[$grupo->id_programa_proceso_grupo]);
    }

    /** Por qué no se le puede cambiar, o null si se puede. */
    public function impedimento(): ?string
    {
        $grupo = $this->grupo();

        if (!$grupo) {
            return 'Todavía no tiene grupo: lo elige al matricularse.';
        }
        if ($this->admitido->admitido_estado == 2) {
            return 'Está retirado. Para cambiarlo de grupo, primero registra su reingreso.';
        }
        if ($this->filas()->contains(fn ($fila) => $this->tieneNotas($fila))) {
            return 'Ya tiene notas registradas en el GRUPO ' . $grupo->grupo_detalle . ', por eso no se puede cambiar.';
        }

        $grupos = $this->opciones();
        if ($grupos->where('id_programa_proceso_grupo', '!=', $grupo->id_programa_proceso_grupo)->isEmpty()) {
            return formatearAdmisionVisual($this->admitido->programa_proceso->admision->admision) . ' solo tiene el GRUPO ' . $grupos->first()?->grupo_detalle . '. No hay otro grupo al que pasarlo.';
        }

        return null;
    }

    public function cambiar(int $idGrupo): ProgramaProcesoGrupo
    {
        return DB::transaction(function () use ($idGrupo) {
            Admitido::whereKey($this->admitido->id_admitido)->lockForUpdate()->first();
            ProgramaProcesoGrupo::where('id_programa_proceso', $this->admitido->id_programa_proceso)->lockForUpdate()->get();

            $cambio = new self($this->admitido->fresh());
            if ($impedimento = $cambio->impedimento()) {
                throw new DomainException($impedimento);
            }

            $nuevo = $cambio->opciones()->firstWhere('id_programa_proceso_grupo', $idGrupo)
                ?? throw new DomainException('Elige un grupo de su proceso.');
            if ($nuevo->id_programa_proceso_grupo == $cambio->grupo()->id_programa_proceso_grupo) {
                throw new DomainException('El estudiante ya está en el GRUPO ' . $nuevo->grupo_detalle . '.');
            }
            if ($nuevo->cupos <= 0) {
                throw new DomainException('El GRUPO ' . $nuevo->grupo_detalle . ' ya no tiene cupos.');
            }

            $filas = $cambio->filas()->concat($cambio->convalidada?->cursos ?? [])->pluck('id_matricula_curso');
            MatriculaCurso::whereIn('id_matricula_curso', $filas)->update(['id_programa_proceso_grupo' => $idGrupo]);
            $cambio->reingreso?->reingreso->update(['id_programa_proceso_grupo' => $idGrupo]);

            return $nuevo;
        });
    }

    /** Cursos activos de su matrícula actual. */
    private function filas(): Collection
    {
        return ($this->matricula?->cursos ?? collect())->where('activo', true)->values();
    }

    private function tieneNotas(MatriculaCurso $fila): bool
    {
        return $fila->estado != 1
            || $fila->nota_evaluacion_permanente !== null
            || $fila->nota_evaluacion_medio_curso !== null
            || $fila->nota_evaluacion_final !== null
            || $fila->nota_promedio_final !== null;
    }
}
