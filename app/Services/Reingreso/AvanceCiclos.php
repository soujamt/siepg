<?php

namespace App\Services\Reingreso;

use App\Models\CursoProgramaPlan;
use App\Models\Matricula\MatriculaCurso;
use App\Models\ProgramaProceso;
use Illuminate\Support\Collection;

/**
 * Qué cursos del plan de un proceso ya tiene un alumno: los que aprobó y los que está llevando en ese mismo proceso.
 *
 * Al registrar un reingreso recibe también las notas que Posgrado está escribiendo, que todavía no están guardadas.
 */
class AvanceCiclos
{
    public const NOTA_APROBATORIA = 14;

    private Collection $cursos; // cursos del plan, por ciclo
    private Collection $aprobados; // id_curso_programa_plan
    private Collection $llevando; // id_curso_programa_plan

    /**
     * @param array<int, array{nota: float, nsp: bool}> $notas por id_curso_programa_plan
     */
    public function __construct(int $idAdmitido, ProgramaProceso $proceso, array $notas = [])
    {
        $this->cursos = CursoProgramaPlan::query()
            ->with('curso')
            ->where('id_programa_plan', $proceso->id_programa_plan)
            ->get()
            ->sortBy('curso.curso_codigo')
            ->groupBy('curso.id_ciclo');

        $filas = MatriculaCurso::query()
            ->join('tbl_matricula', 'tbl_matricula.id_matricula', 'tbl_matricula_curso.id_matricula')
            ->join('programa_proceso_grupo', 'programa_proceso_grupo.id_programa_proceso_grupo', 'tbl_matricula_curso.id_programa_proceso_grupo')
            ->where('tbl_matricula.id_admitido', $idAdmitido)
            ->where('tbl_matricula.estado', 1)
            ->get([
                'tbl_matricula_curso.id_curso_programa_plan',
                'tbl_matricula_curso.estado',
                'tbl_matricula_curso.activo',
                'programa_proceso_grupo.id_programa_proceso',
            ]);

        $notas = collect($notas);
        $aprobadas = $notas->filter(fn ($nota) => !$nota['nsp'] && $nota['nota'] >= self::NOTA_APROBATORIA)->keys();

        $this->aprobados = $filas->where('estado', 2)->pluck('id_curso_programa_plan')->merge($aprobadas)->unique();
        $this->llevando = $filas->where('estado', 1)->where('activo', true)
            ->where('id_programa_proceso', $proceso->id_programa_proceso)
            ->pluck('id_curso_programa_plan')
            ->diff($notas->keys()) // con la nota que escribe Posgrado, ese curso ya terminó
            ->diff($this->aprobados)
            ->unique();
    }

    public function cursos(int $ciclo): Collection
    {
        return $this->cursos->get($ciclo, collect())->values();
    }

    public function aprobados(int $ciclo): Collection
    {
        return $this->cursos($ciclo)->whereIn('id_curso_programa_plan', $this->aprobados)->values();
    }

    public function llevando(int $ciclo): Collection
    {
        return $this->cursos($ciclo)->whereIn('id_curso_programa_plan', $this->llevando)->values();
    }

    public function faltantes(int $ciclo): Collection
    {
        return $this->cursos($ciclo)
            ->whereNotIn('id_curso_programa_plan', $this->aprobados)
            ->whereNotIn('id_curso_programa_plan', $this->llevando)
            ->values();
    }

    public function completo(int $ciclo): bool
    {
        return $this->cursos($ciclo)->isNotEmpty() && $this->faltantes($ciclo)->isEmpty();
    }

    /** Cuántos ciclos seguidos tiene completos, desde el ciclo I. */
    public function ciclosCompletos(): int
    {
        $ciclos = 0;
        while ($this->completo($ciclos + 1)) {
            $ciclos++;
        }

        return $ciclos;
    }
}
