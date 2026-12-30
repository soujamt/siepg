<?php

namespace App\Services\Tramite;

use App\Models\Matricula;
use App\Models\Pago;
use App\Models\Tramite\Expediente;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Lo que SIEPG sabe de los pagos de enseñanza de un estudiante y de los ciclos en que se matriculó. Es lo que Contabilidad ve junto a
 * la pregunta «¿tiene deudas?», y de aquí sale también el pago que el estudiante registró después de que se le informó una deuda.
 * SIEPG no dice a qué ciclo corresponde cada pago.
 */
final class PagosDeEnsenanza
{
    /** «Costo por Enseñanza» en concepto_pago: las pensiones. */
    private const CONCEPTO = 7;

    /** pago.pago_verificacion: lo que Contabilidad resolvió en Pagos de SIEPG. */
    private const POR_VALIDAR = 1;

    private const VALIDADO = 2;

    /** @param  Collection<int, Pago>  $pagos  validados y por validar, del más reciente al más antiguo */
    private function __construct(private readonly Expediente $expediente, private readonly Collection $pagos)
    {
    }

    public static function de(Expediente $expediente): self
    {
        return new self($expediente, Pago::query()
            ->where('id_persona', $expediente->id_persona)
            ->where('id_concepto_pago', self::CONCEPTO)
            ->whereIn('pago_verificacion', [self::POR_VALIDAR, self::VALIDADO])
            ->orderByDesc('pago_fecha')
            ->orderByDesc('id_pago')
            ->get()
            ->toBase());
    }

    /** @return Collection<int, Pago> */
    public function todos(): Collection
    {
        return $this->pagos;
    }

    /** @return Collection<int, Pago> */
    public function validados(): Collection
    {
        return $this->pagos->filter(fn (Pago $pago) => self::validado($pago))->values();
    }

    /** @return Collection<int, Pago> los que registró en Mis pagos desde esa fecha, por ejemplo desde que se le informó una deuda */
    public function registradosDesde(CarbonInterface $fecha): Collection
    {
        return $this->pagos->filter(fn (Pago $pago) => $pago->created_at !== null && $fecha->lt($pago->created_at))->values();
    }

    public static function validado(Pago $pago): bool
    {
        return (int) $pago->pago_verificacion === self::VALIDADO;
    }

    /** "20 pagos · S/ 7,000.00" */
    public static function resumen(Collection $pagos): string
    {
        return $pagos->count().' '.($pagos->count() === 1 ? 'pago' : 'pagos').' · '.Texto::soles($pagos->sum('pago_monto'));
    }

    /**
     * Los ciclos en que se matriculó y desde cuándo: "I, II, III y IV · de 2024-I a 2025-II". Null si SIEPG no tiene matrículas suyas.
     * El ciclo sale de los cursos que llevó en cada matrícula.
     */
    public function matriculas(): ?string
    {
        if (! $this->expediente->id_admitido) {
            return null;
        }

        $matriculas = Matricula::query()
            ->where('id_admitido', $this->expediente->id_admitido)
            ->where('matricula_estado', 1)
            ->with(['matriculaCursos' => fn ($cursos) => $cursos->where('matricula_curso_estado', '!=', 0), 'matriculaCursos.curso_programa_plan.curso.ciclo'])
            ->orderBy('matricula_fecha_creacion')
            ->get();

        if ($matriculas->isEmpty()) {
            return null;
        }

        $ciclos = $matriculas->flatMap->matriculaCursos
            ->map(fn ($curso) => $curso->curso_programa_plan?->curso?->ciclo)
            ->filter()
            ->unique('id_ciclo')
            ->sortBy('id_ciclo')
            ->pluck('ciclo');
        $periodos = $matriculas->map(fn (Matricula $matricula) => ConstanciaPdf::periodo($matricula->matricula_proceso))->filter()->unique()->values();

        return implode(' · ', array_filter([
            Texto::enumerar($ciclos->all()),
            $periodos->count() > 1 ? "de {$periodos->first()} a {$periodos->last()}" : (string) $periodos->first(),
        ])) ?: null;
    }
}
