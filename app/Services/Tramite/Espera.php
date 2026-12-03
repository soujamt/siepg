<?php

namespace App\Services\Tramite;

use Carbon\CarbonInterface;

/**
 * Cuánto lleva un expediente en su paso actual, en días hábiles (de lunes a viernes; no descuenta feriados).
 * Desde ALERTA días se marca en ámbar y desde DEMORA en rojo, siempre con ícono y texto.
 * Lo calcula Expediente::espera() a partir de Expediente::scopeConEspera o de su historial.
 */
class Espera
{
    public const ALERTA = 3;

    public const DEMORA = 7;

    public function __construct(
        public readonly int $dias,
        public readonly CarbonInterface $desde,
    ) {
    }

    public static function desde(CarbonInterface $fecha): self
    {
        return new self((int) $fecha->copy()->startOfDay()->diffInWeekdays(now()->startOfDay()), $fecha);
    }

    /** Color de Metronic: null (a tiempo), warning o danger. */
    public function nivel(): ?string
    {
        return match (true) {
            $this->dias >= self::DEMORA => 'danger',
            $this->dias >= self::ALERTA => 'warning',
            default => null,
        };
    }

    /** Boxicons, para <x-tramite.icon>. */
    public function icono(): string
    {
        return match ($this->nivel()) {
            'danger' => 'alarm-exclamation',
            'warning' => 'alarm',
            default => 'clock',
        };
    }

    /** "Hoy", "1 día", "4 días". */
    public function texto(): string
    {
        return match ($this->dias) {
            0 => 'Hoy',
            1 => '1 día',
            default => "{$this->dias} días",
        };
    }

    /** Para el title del indicador. */
    public function detalle(): string
    {
        $estado = match ($this->nivel()) {
            'danger' => 'Demorado: ',
            'warning' => 'Por vencer: ',
            default => '',
        };

        return $estado.($this->dias === 1 ? '1 día hábil' : "{$this->dias} días hábiles")
            .' en este paso, desde el '.$this->desde->format('d/m/Y H:i');
    }
}
