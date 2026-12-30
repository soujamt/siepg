<?php

namespace App\Mail\Tramite;

use App\Models\Tramite\Area;
use App\Models\Tramite\Expediente;
use App\Services\Tramite\Texto;

/** Se cerró la cuenta que creó, porque sus datos no son los de su récord, y con ella su solicitud. Lleva el motivo y a dónde escribir. */
class CuentaCerradaMail extends CorreoDeExpediente
{
    /** @param  list<string>  $anulados  los códigos de los expedientes que se anularon con la cuenta */
    public function __construct(Expediente $expediente, protected Area $area, protected string $motivo, protected array $anulados)
    {
        parent::__construct($expediente);
    }

    protected function asunto(): string
    {
        return 'Cerramos la cuenta que creaste para tus trámites';
    }

    protected function titulo(): string
    {
        return 'Cerramos la cuenta que creaste';
    }

    protected function vista(): string
    {
        return 'cuenta-cerrada';
    }

    protected function firma(): string
    {
        return $this->area->oficina();
    }

    protected function datos(): array
    {
        return parent::datos() + [
            'motivo' => $this->motivo,
            'anulados' => $this->anulados,
            'monto' => Texto::soles($this->expediente->pago?->pago_monto ?? $this->expediente->monto),
        ];
    }
}
