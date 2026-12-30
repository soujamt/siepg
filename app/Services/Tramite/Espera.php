<?php

namespace App\Services\Tramite;

use Carbon\CarbonInterface;

/**
 * Cuánto lleva un expediente en su paso actual, en días hábiles (DiasHabiles).
 * Desde ALERTA días lleva el reloj ámbar, siempre con su texto. Lo calcula Expediente::espera() a partir de
 * Expediente::scopeConEspera o de su historial.
 */
class Espera
{
    public const ALERTA = 3;

    public function __construct(
        public readonly int $dias,
        public readonly CarbonInterface $desde,
    ) {
    }

    public static function desde(CarbonInterface $fecha): self
    {
        return new self(DiasHabiles::entre($fecha, now()), $fecha);
    }

    /** Lleva ALERTA días hábiles o más. */
    public function tarde(): bool
    {
        return $this->dias >= self::ALERTA;
    }

    /** "Hoy", "1 día hábil", "4 días hábiles". */
    public function texto(): string
    {
        return match ($this->dias) {
            0 => 'Hoy',
            1 => '1 día hábil',
            default => "{$this->dias} días hábiles",
        };
    }

    /** "desde hoy", "desde ayer" o "desde el 15/12": cuándo llegó a su paso, dicho en una frase. */
    public function desdeCuando(): string
    {
        return match (true) {
            $this->desde->isToday() => 'desde hoy',
            $this->desde->isYesterday() => 'desde ayer',
            default => 'desde el '.$this->desde->format('d/m'),
        };
    }
}
