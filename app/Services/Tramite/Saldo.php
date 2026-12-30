<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\ClaseInforme;
use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;

/** La última deuda que Contabilidad le informó al estudiante: cuánto le falta y de qué ciclos. Usa informes y evaluaciones.area. */
final class Saldo
{
    /** @param  list<array{ciclo: string, detalle: string, saldo: float}>  $ciclos  los que tienen saldo; vacía si no se anotaron */
    private function __construct(public readonly ?float $total, public readonly array $ciclos)
    {
    }

    public static function de(Expediente $expediente): self
    {
        $informe = $expediente->informes->where('clase', ClaseInforme::Deuda)->last();
        $total = $informe?->monto_deuda ?? $expediente->revisionDe(Area::CONTABILIDAD)?->monto_deuda;

        return new self($total === null ? null : (float) $total, CuadroDeuda::guardado($informe?->cuadro)->conSaldo());
    }

    /** "S/ 2,450.00" */
    public function monto(string $siNoSeSabe = 'su saldo pendiente'): string
    {
        return $this->total === null ? $siNoSeSabe : Texto::soles($this->total);
    }

    /** "dos ciclos con saldo"; "un saldo pendiente" si Contabilidad no dijo de qué ciclos. */
    public function enCiclos(): string
    {
        return $this->ciclos === [] ? 'un saldo pendiente' : Texto::cuantos(count($this->ciclos), 'ciclo').' con saldo';
    }
}
