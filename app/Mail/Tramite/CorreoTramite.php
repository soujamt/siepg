<?php

namespace App\Mail\Tramite;

use App\Models\Persona;
use App\Services\Tramite\Contacto;
use App\Services\Tramite\Texto;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Base de los correos del módulo de trámite al estudiante. Todos usan resources/views/tramite/correos/layout.blade.php: el título dice
 * qué tiene que hacer o qué pasó, los firma la oficina que lo revisó y el pie dice a dónde escribir.
 *
 * Ojo: Laravel pasa a la vista las propiedades públicas del correo y pisan los datos de datos(); por eso las de cada correo son
 * protected y la vista recibe solo lo que datos() prepara.
 */
abstract class CorreoTramite extends Mailable
{
    /** En la vista previa del navegador el logo va por URL, porque no se puede mostrar incrustado (cid:). */
    private bool $vistaPrevia = false;

    public function enVistaPrevia(): static
    {
        $this->vistaPrevia = true;

        return $this;
    }

    abstract protected function asunto(): string;

    /** Vista dentro de resources/views/tramite/correos. */
    abstract protected function vista(): string;

    /** A quién se le escribe. */
    abstract protected function persona(): ?Persona;

    /** La oficina que lo envía. */
    abstract protected function firma(): string;

    /** El título dentro del correo, cuando no es el mismo asunto. */
    protected function titulo(): string
    {
        return $this->asunto();
    }

    /** A dónde escribir si tiene una duda. */
    protected function escribir(): string
    {
        return Contacto::MESA_DE_PARTES;
    }

    /** Datos propios de cada correo. */
    protected function datos(): array
    {
        return [];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->asunto());
    }

    public function content(): Content
    {
        return new Content(
            view: 'tramite.correos.'.$this->vista(),
            with: [
                'asunto' => $this->asunto(),
                'titulo' => $this->titulo(),
                'nombre' => $this->saludo(),
                'firma' => $this->firma(),
                'escribir' => $this->escribir(),
                'vistaPrevia' => $this->vistaPrevia,
            ] + $this->datos(),
        );
    }

    /** Sus nombres de pila. En SIEPG están en mayúsculas: "ANA MARÍA" → "Ana María". */
    private function saludo(): string
    {
        $persona = $this->persona();

        return Texto::titulo(trim((string) ($persona?->nombre ?: $persona?->nombre_completo)));
    }
}
