<?php

namespace App\Mail\Tramite;

use App\Models\Tramite\Expediente;
use App\Services\Tramite\Texto;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Base de los correos del módulo de trámite al estudiante.
 * Todos usan resources/views/tramite/correos/layout.blade.php y reciben el saludo, el expediente,
 * el tipo de constancia y el enlace a la plataforma.
 *
 * Ojo: Laravel pasa a la vista las propiedades públicas del correo y pisan los datos de datos();
 * por eso las de cada correo son protected y la vista recibe solo lo que datos() prepara.
 */
abstract class CorreoTramite extends Mailable
{
    /** En la vista previa del navegador el logo va por URL, porque no se puede mostrar incrustado (cid:). */
    private bool $vistaPrevia = false;

    public function __construct(public Expediente $expediente)
    {
    }

    public function enVistaPrevia(): static
    {
        $this->vistaPrevia = true;

        return $this;
    }

    abstract protected function asunto(): string;

    /** Vista dentro de resources/views/tramite/correos. */
    abstract protected function vista(): string;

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
                'nombre' => $this->nombreDelEstudiante(),
                'tipo' => $this->expediente->tipo->nombre,
                'enlace' => route('plataforma.inicio'),
                'vistaPrevia' => $this->vistaPrevia,
            ] + $this->datos(),
        );
    }

    /** En SIEPG los nombres están en mayúsculas: "ANA MARÍA" → "Ana María". */
    private function nombreDelEstudiante(): string
    {
        $persona = $this->expediente->persona;
        $nombre = trim((string) ($persona->nombre ?: $persona->nombre_completo));

        return Texto::titulo($nombre);
    }
}
