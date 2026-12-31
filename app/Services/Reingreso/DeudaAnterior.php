<?php

namespace App\Services\Reingreso;

use App\Models\Admitido;
use App\Models\Matricula\Matricula;
use App\Models\Mensualidad;
use App\Models\Pago;
use Illuminate\Support\Collection;

/**
 * La enseñanza que un alumno dejó sin pagar antes de reingresar.
 *
 * Solo avisa, no impide el reingreso ni la matrícula: la constancia de no adeudo la da Posgrado.
 */
class DeudaAnterior
{
    private function __construct(
        /** @var Collection<int, Matricula> las que no terminó de pagar */
        public readonly Collection $matriculas,
        public readonly float $total,
        public readonly float $pagado,
        /** Pagos que ya registró y Contabilidad todavía no valida. */
        public readonly float $enRevision,
    ) {
    }

    /** Lo que debe de sus matrículas, o null si no debe nada. */
    public static function de(Admitido $admitido, array $sinContar = []): ?self
    {
        $cuentas = Matricula::query()
            ->with('admitido', 'cursos.cursoProgramaPlan.curso')
            ->where('id_admitido', $admitido->id_admitido)
            ->where('estado', 1)
            ->whereNotNull('id_pago') // la de las notas convalidadas no se cobra
            ->whereNotIn('id_matricula', $sinContar)
            ->orderBy('id_matricula')
            ->get()
            ->map(fn (Matricula $matricula) => [
                'matricula' => $matricula,
                'total' => MatriculaReingreso::costoEnseñanza($matricula->proceso(), $matricula->cursos->sum('cursoProgramaPlan.curso.curso_credito')),
                'pagado' => (float) calcularMontoPagadoCostoPorEnsenhanzaEstudiante($admitido->id_admitido, $matricula->id_matricula),
                'enRevision' => (float) Pago::whereIn('id_pago', Mensualidad::where('id_matricula', $matricula->id_matricula)->pluck('id_pago'))->where('pago_verificacion', 1)->sum('pago_monto'),
            ])
            ->filter(fn ($cuenta) => round($cuenta['total'] - $cuenta['pagado'], 2) > 0);

        return $cuentas->isEmpty()
            ? null
            : new self($cuentas->pluck('matricula'), $cuentas->sum('total'), $cuentas->sum('pagado'), $cuentas->sum('enRevision'));
    }

    public function monto(): float
    {
        return $this->total - $this->pagado;
    }

    /** «ciclo I», «ciclos I y II». */
    public function ciclos(): string
    {
        $ciclos = $this->matriculas->pluck('ciclo')->unique()->sort()->map(fn ($ciclo) => convertirNumeroARomano($ciclo));

        return ($ciclos->count() == 1 ? 'ciclo ' : 'ciclos ') . $ciclos->join(', ', ' y ');
    }
}
