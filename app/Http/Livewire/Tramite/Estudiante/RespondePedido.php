<?php

namespace App\Http\Livewire\Tramite\Estudiante;

use App\Exceptions\Tramite\TramiteException;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Requisito;
use App\Services\Tramite\FlujoExpediente;
use App\Services\Tramite\Pedido;
use App\Services\Tramite\Pendientes;
use App\Services\Tramite\Texto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * La respuesta del estudiante a lo que una oficina le pidió corregir (Pedido): los PDF corregidos, los documentos que ya entregó en
 * físico y un mensaje. Se responde en el expediente o en Mis trámites, con el mismo formulario (livewire/estudiante/corregir).
 */
trait RespondePedido
{
    use AdjuntaPdf;

    /** El mensaje para la oficina. */
    public string $comentario = '';

    /** Los documentos en físico que ya entregó: códigos de CarpetaDeIngreso::DOCUMENTOS. */
    public array $entregados = [];

    /** El trámite que está corrigiendo; null si no tiene ninguno abierto. */
    abstract protected function queCorrige(): ?Expediente;

    /** Cierra el formulario y vuelve a leer el trámite: se muestra como está ahora. */
    abstract protected function cerrarFormulario(): void;

    protected function porAdjuntar(): Collection
    {
        $expediente = $this->queCorrige();

        return ($expediente ? Pedido::pendiente($expediente) : null)?->porAdjuntar() ?? collect();
    }

    /** Envía la respuesta y devuelve cómo quedó el trámite. Null si falta algo, que se dice en su campo, o si ya no se puede. */
    private function responder(FlujoExpediente $flujo): ?Expediente
    {
        $expediente = $this->queCorrige();

        if ($expediente === null || ! Gate::allows('subsanar', $expediente)) {
            $this->yaCambio();

            return null;
        }

        $this->validate(['comentario' => ['nullable', 'string', 'max:500']]);

        if (! $this->completa(Pedido::pendiente($expediente))) {
            return null;
        }

        try {
            $expediente = $flujo->subsanar($expediente, auth()->user(), $this->archivos, $this->comentario, $this->entregados);
        } catch (TramiteException $e) {
            $this->dispatchBrowserEvent('toast', ['tipo' => 'error', 'mensaje' => $e->getMessage()]);

            return null;
        }

        $this->soltarRespuesta();
        $this->avisarPendientes();

        return $expediente->cargarDetalle();
    }

    /** Dice en su sitio lo que falta. FlujoExpediente::subsanar lo vuelve a revisar. */
    private function completa(?Pedido $pedido): bool
    {
        $this->resetErrorBag();

        if ($pedido === null) {
            return true;
        }

        // Los que la oficina marcó; en los opcionales, solo el que eligió mal
        foreach ($this->sinAdjuntar() as $requisito) {
            if ($pedido->requisitos->contains('codigo', $requisito->codigo) || isset($this->problemas[$requisito->codigo])) {
                $this->addError("archivos.{$requisito->codigo}", $this->faltaCorregido($requisito));
            }
        }

        if ($pedido->fisico !== [] && array_intersect(array_keys($pedido->fisico), $this->entregados) === []) {
            $this->addError('entregados', 'Marca los que ya entregaste. Si todavía no los llevas, avísalo cuando lo hagas.');
        }

        if ($pedido->requisitos->isEmpty() && $pedido->fisico === [] && array_filter($this->archivos) === [] && trim($this->comentario) === '') {
            $this->addError('comentario', "Adjunta el documento corregido o escríbele a {$pedido->oficina()} qué corregiste.");
        }

        return $this->getErrorBag()->isEmpty();
    }

    /** "Adjunta tu récord académico corregido." */
    private function faltaCorregido(Requisito $requisito): string
    {
        return 'Adjunta '.Texto::conArticulo($requisito->nombre, 'tu').' corregid'.Texto::terminacion([$requisito->nombre]).'.';
    }

    /** Alguien avanzó el trámite mientras tenía la página abierta: por ejemplo, se anuló. Se muestra cómo está ahora. */
    private function yaCambio(): void
    {
        $this->soltarRespuesta();
        $this->avisarPendientes();
        $this->dispatchBrowserEvent('toast', ['tipo' => 'info', 'titulo' => 'Tu trámite cambió', 'mensaje' => 'Aquí lo ves como está ahora.']);
    }

    private function soltarRespuesta(): void
    {
        $this->reset('archivos', 'problemas', 'comentario', 'entregados');
        $this->resetErrorBag();
        $this->cerrarFormulario();
    }

    /** El menú y la campanita son del layout, que Livewire no vuelve a pintar: los cambia tramite.js. */
    private function avisarPendientes(): void
    {
        $this->dispatchBrowserEvent('tramite-pendientes', app(Pendientes::class)->evento(auth()->user()));
    }
}
