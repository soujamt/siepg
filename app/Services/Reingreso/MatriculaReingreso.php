<?php

namespace App\Services\Reingreso;

use App\Models\Admitido;
use App\Models\ConceptoPago;
use App\Models\CostoEnseñanza;
use App\Models\Matricula\Matricula;
use App\Models\Matricula\MatriculaCurso;
use App\Models\Matricula\PreMatriculaCurso;
use App\Models\MatriculaGestion;
use App\Models\Pago;
use App\Models\ProgramaProceso;
use App\Models\Reingreso;
use App\Services\Matricula\CodigoMatricula;
use DomainException;
use Illuminate\Support\Collection;

/**
 * Matrícula de un reingresante en lo que le falta del ciclo I.
 *
 * Al registrar el reingreso, Posgrado elige el grupo y hasta cuándo puede matricularse. Con eso el alumno paga y se
 * matricula solo, sin abrir el ciclo I para todos.
 *
 * Los reingresos anteriores a este cambio no tienen el grupo guardado: para ellos de() devuelve null y todo sigue
 * como antes.
 */
class MatriculaReingreso
{
    /** Días que tiene para pagar y matricularse si Posgrado no pone otra fecha. */
    public const DIAS = 10;

    public const MATRICULADO = 'matriculado';
    public const COMPLETO = 'completo'; // no le falta nada del ciclo I
    public const PENDIENTE = 'pendiente';
    public const VENCIDA = 'vencida';
    public const SIN_FECHA = 'sin_fecha'; // le falta algo, pero al registrar el reingreso no le faltaba nada
    public const SIN_CURSOS = 'sin_cursos'; // el proceso todavía no tiene cargados los cursos del ciclo I

    public const PAGO_OBSERVADO = 'observado';
    public const PAGO_EN_REVISION = 'revision';
    public const PAGO_VALIDADO = 'validado';

    public const CONCEPTO_MATRICULA = 3;
    public const CONCEPTO_EXTEMPORANEA = 5;

    private const CREDITOS_MAXIMOS = 22;

    private ?AvanceCiclos $avance = null;
    private ?Collection $matriculas = null;
    private ?Collection $pagos = null;

    private function __construct(public readonly Admitido $admitido, public readonly Reingreso $reingreso)
    {
    }

    public static function de(?Admitido $admitido): ?self
    {
        if (!$admitido) {
            return null;
        }

        $reingreso = Reingreso::query()
            ->where('id_admitido', $admitido->id_admitido)
            ->where('reingreso_estado', 1)
            ->orderBy('id_reingreso', 'desc')
            ->first();

        if (!$reingreso?->id_programa_proceso_grupo || $reingreso->id_programa_proceso != $admitido->id_programa_proceso) {
            return null;
        }

        return new self($admitido, $reingreso);
    }

    public static function fechaLimitePorDefecto(): string
    {
        return now()->addDays(self::DIAS)->toDateString();
    }

    // -- situación ---------------------------------------------------------------------------------------------------

    public function estado(): string
    {
        $posteriores = $this->matriculas()->filter(fn ($matricula) => $matricula->fecha_matricula->toDateString() >= $this->fechaReingreso());

        if ($posteriores->contains('ciclo', 1)) {
            return self::MATRICULADO;
        }
        if ($this->avance()->cursos(1)->isEmpty()) {
            return self::SIN_CURSOS;
        }
        if ($this->faltantes()->isEmpty()) {
            return self::COMPLETO;
        }
        if ($posteriores->isNotEmpty()) {
            return self::MATRICULADO;
        }
        if (!$this->reingreso->reingreso_fecha_limite) {
            return self::SIN_FECHA;
        }

        return $this->reingreso->reingreso_fecha_limite >= now()->toDateString() ? self::PENDIENTE : self::VENCIDA;
    }

    /** Puede pagar y matricularse ahora mismo en lo que le falta del ciclo I. */
    public function habilitada(): bool
    {
        return $this->estado() === self::PENDIENTE && !$this->tieneAbiertoOtroCiclo();
    }

    /** Cursos del ciclo I que le faltan. */
    public function faltantes(): Collection
    {
        return $this->avance()->faltantes(1);
    }

    /** Cursos del ciclo I que ya tiene aprobados. */
    public function aprobados(): Collection
    {
        return $this->avance()->aprobados(1);
    }

    /** Matrícula por la que paga su enseñanza: la última del proceso al que reingresó, o ninguna si aún no se matricula. */
    public function matriculaVigente(): ?Matricula
    {
        return $this->matriculas()->last();
    }

    /** Lo que dejó sin pagar en los procesos de antes de reingresar, o null si no debe nada. */
    public function deudaAnterior(): ?DeudaAnterior
    {
        return DeudaAnterior::de($this->admitido, $this->matriculas()->pluck('id_matricula')->all());
    }

    /** Ciclo en el que le toca matricularse: el primero que no tiene completo, después del último que llevó en este proceso. */
    public function siguienteCiclo(): int
    {
        $total = (int) $this->proceso()->programa_plan->programa->duracion_ciclos;
        $ciclo = (int) $this->matriculas()->max('ciclo') + 1;

        while ($ciclo < $total && $this->avance()->completo($ciclo)) {
            $ciclo++;
        }

        return min($ciclo, $total);
    }

    /** Periodo de sus cursos: el del proceso en el ciclo I («2026 - 2») y el del ciclo en los siguientes, como el resto del grupo. */
    public function periodo(int $ciclo): string
    {
        $admision = $this->proceso()->admision;

        return $admision->admision_año . ' - ' . ($ciclo <= 1 ? $admision->admision_convocatoria : $ciclo);
    }

    // -- pago --------------------------------------------------------------------------------------------------------

    /** Pagos de matrícula sin usar que registró después del reingreso. Los anteriores no sirven: siempre es un pago nuevo. */
    public function pagos(): Collection
    {
        return $this->pagos ??= Pago::query()
            ->with('concepto_pago')
            ->where('pago_documento', $this->admitido->persona->numero_documento)
            ->whereIn('id_concepto_pago', [self::CONCEPTO_MATRICULA, self::CONCEPTO_EXTEMPORANEA])
            ->where('pago_estado', '!=', 2)
            ->where('created_at', '>=', $this->reingreso->reingreso_fecha_creacion)
            ->orderBy('id_pago', 'desc')
            ->get();
    }

    public function pagosValidados(): Collection
    {
        return $this->pagos()->where('pago_verificacion', 2)->where('pago_estado', 1)->values();
    }

    public function estadoPago(): ?string
    {
        return match (true) {
            $this->pagosValidados()->isNotEmpty() => self::PAGO_VALIDADO,
            $this->pagos()->contains('pago_verificacion', 1) => self::PAGO_EN_REVISION,
            $this->pagos()->isNotEmpty() => self::PAGO_OBSERVADO,
            default => null,
        };
    }

    /** Concepto que corresponde a la fecha en que pagó: matrícula normal o extemporánea, según las fechas del proceso. */
    public function conceptoSegunFecha(string $fecha): int
    {
        return self::conceptoDelProceso($this->proceso(), $fecha);
    }

    public static function conceptoDelProceso(ProgramaProceso $proceso, string $fecha): int
    {
        return $fecha <= $proceso->admision->admision_fecha_fin_matricula ? self::CONCEPTO_MATRICULA : self::CONCEPTO_EXTEMPORANEA;
    }

    /** Conceptos de matrícula que puede registrar ahora. */
    public function conceptosHabilitados(): array
    {
        if (!$this->habilitada() || in_array($this->estadoPago(), [self::PAGO_EN_REVISION, self::PAGO_VALIDADO])) {
            return [];
        }

        // si reingresó en las fechas de matrícula normal, pudo pagar en esos días y registrarlo después
        return array_values(array_unique([
            $this->conceptoSegunFecha(now()->toDateString()),
            $this->conceptoSegunFecha($this->fechaReingreso()),
        ]));
    }

    public function montoMatricula(): float
    {
        return (float) ConceptoPago::find($this->conceptoSegunFecha(now()->toDateString()))->concepto_pago_monto;
    }

    // -- matrícula ---------------------------------------------------------------------------------------------------

    /** Por qué no puede matricularse, o null si puede. */
    public function impedimento(): ?string
    {
        if ($this->habilitada()) {
            return null;
        }

        return match (true) {
            $this->estado() === self::VENCIDA => 'Tu plazo para matricularte venció el ' . $this->fechaLimite() . '.',
            $this->estado() === self::MATRICULADO && $this->matriculaVigente()->ciclo == 1 => 'Ya estás matriculado en lo que te faltaba del ciclo I.',
            default => 'No existe una matrícula activa en estos momentos.',
        };
    }

    public function matricular(array $cursos, int $idPago): Matricula
    {
        return CodigoMatricula::enTurno(function () use ($cursos, $idPago) {
            // el alumno queda bloqueado hasta terminar: dos clics seguidos no crean dos matrículas
            Admitido::whereKey($this->admitido->id_admitido)->lockForUpdate()->first();
            $this->avance = $this->matriculas = $this->pagos = null;

            if ($impedimento = $this->impedimento()) {
                throw new DomainException($impedimento);
            }

            $pago = $this->pagosValidados()->firstWhere('id_pago', $idPago)
                ?? throw new DomainException('Debe seleccionar un pago para generar la matrícula');
            $elegidos = $this->faltantes()->whereIn('id_curso_programa_plan', $cursos);

            if ($elegidos->isEmpty()) {
                throw new DomainException('Debe seleccionar un curso para generar la matrícula');
            }
            if ($elegidos->sum('curso.curso_credito') > self::CREDITOS_MAXIMOS) {
                throw new DomainException('No puede seleccionar más de ' . self::CREDITOS_MAXIMOS . ' créditos para matricularse');
            }

            // los cursos anteriores dejan de estar activos, menos los que siga llevando en este mismo proceso
            MatriculaCurso::query()
                ->whereHas('matricula', fn ($query) => $query->where('id_admitido', $this->admitido->id_admitido))
                ->whereNotIn('id_curso_programa_plan', $this->avance()->llevando(1)->pluck('id_curso_programa_plan'))
                ->where('activo', 1)
                ->update(['activo' => 0]);

            $matricula = new Matricula();
            $matricula->id_matricula_gestion = null;
            $matricula->id_admitido = $this->admitido->id_admitido;
            $matricula->ciclo = 1;
            $matricula->codigo = CodigoMatricula::siguiente();
            $matricula->fecha_matricula = now()->toDateString();
            $matricula->id_pago = $pago->id_pago;
            $matricula->save();

            foreach ($elegidos as $curso) {
                $matriculaCurso = new MatriculaCurso();
                $matriculaCurso->id_matricula = $matricula->id_matricula;
                $matriculaCurso->id_curso_programa_plan = $curso->id_curso_programa_plan;
                $matriculaCurso->id_programa_proceso_grupo = $this->reingreso->id_programa_proceso_grupo;
                $matriculaCurso->id_docente = null;
                $matriculaCurso->periodo = $this->periodo(1);
                $matriculaCurso->es_acta_reingreso = 1;
                $matriculaCurso->id_reingreso = $this->reingreso->id_reingreso;
                $matriculaCurso->save();
            }

            $pago->pago_estado = 2;
            $pago->save();

            PreMatriculaCurso::where('id_admitido', $this->admitido->id_admitido)
                ->where('id_ciclo', 1)
                ->where('estado', 1)
                ->update(['estado' => 0]);

            $this->avance = $this->matriculas = $this->pagos = null;

            return $matricula;
        });
    }

    // -- datos para mostrar ------------------------------------------------------------------------------------------

    public function fechaLimite(): string
    {
        return date('d/m/Y', strtotime($this->reingreso->reingreso_fecha_limite));
    }

    public function proceso(): ProgramaProceso
    {
        return $this->admitido->programa_proceso;
    }

    public static function costoEnseñanza(ProgramaProceso $proceso, int $creditos): float
    {
        $costo = CostoEnseñanza::query()
            ->where('id_plan', $proceso->programa_plan->id_plan)
            ->where('programa_tipo', $proceso->programa_plan->programa->programa_tipo)
            ->first();

        return $creditos * (float) $costo?->costo_credito;
    }

    // ----------------------------------------------------------------------------------------------------------------

    private function fechaReingreso(): string
    {
        return substr($this->reingreso->reingreso_fecha_creacion, 0, 10);
    }

    private function avance(): AvanceCiclos
    {
        return $this->avance ??= new AvanceCiclos($this->admitido->id_admitido, $this->proceso());
    }

    /** Matrículas pagadas en el proceso al que reingresó. La de las notas convalidadas no tiene pago y no cuenta. */
    private function matriculas(): Collection
    {
        return $this->matriculas ??= Matricula::query()
            ->where('id_admitido', $this->admitido->id_admitido)
            ->where('estado', 1)
            ->whereNotNull('id_pago')
            ->whereHas('cursos.programaProcesoGrupo', fn ($query) => $query->where('id_programa_proceso', $this->admitido->id_programa_proceso))
            ->orderBy('id_matricula')
            ->get();
    }

    /** Si volvió a su mismo proceso puede tener abierta la matrícula de su siguiente ciclo, y esa va primero. */
    private function tieneAbiertoOtroCiclo(): bool
    {
        $ciclo = $this->siguienteCiclo();

        return $ciclo > 1 && MatriculaGestion::query()
            ->where('id_programa_proceso', $this->admitido->id_programa_proceso)
            ->where('id_ciclo', $ciclo)
            ->where('matricula_gestion_estado', 1)
            ->where('matricula_gestion_fecha_inicio', '<=', now()->toDateString())
            ->where('matricula_gestion_fecha_extemporanea_fin', '>=', now()->toDateString())
            ->exists();
    }
}
