<?php

namespace App\Mail\Tramite;

use App\Services\Tramite\Pedido;
use App\Services\Tramite\Texto;

/** Una oficina le pidió corregir sus documentos, traer otros en físico o las dos cosas. El asunto dice qué tiene que hacer. */
class ExpedienteObservadoMail extends CorreoDeExpediente
{
    protected function asunto(): string
    {
        $pedido = $this->pedido();
        $traer = 'trae '.Texto::cuantos(count($pedido->fisico), 'documento');

        return match (true) {
            $pedido->soloFisico() => ucfirst($traer),
            $pedido->fisico !== [] => "Corrige {$pedido->queCorregir()} y {$traer}",
            default => "Corrige {$pedido->queCorregir()}",
        }.' para seguir con tu constancia';
    }

    protected function vista(): string
    {
        return 'observado';
    }

    protected function firma(): string
    {
        return $this->pedido()->oficina();
    }

    protected function datos(): array
    {
        return parent::datos() + ['pedido' => $this->pedido(), 'boton' => $this->boton()];
    }

    /** "Corregir mi récord", "Corregir mis documentos" o, si solo tiene que traerlos, "Ver mi trámite". */
    private function boton(): string
    {
        $pedido = $this->pedido();

        return match (true) {
            $pedido->fisico !== [] => 'Ver mi trámite',
            $pedido->requisitos->isEmpty() => 'Corregir mi solicitud',
            $pedido->requisitos->count() === 1 => 'Corregir mi '.Texto::minuscula((string) strtok($pedido->requisitos->first()->nombre, ' ')),
            default => 'Corregir mis documentos',
        };
    }

    private function pedido(): Pedido
    {
        return Pedido::de($this->expediente->loadMissing(Pedido::USA));
    }
}
