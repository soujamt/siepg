<?php

namespace App\Http\Livewire\Tramite\Estudiante;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Exceptions\Tramite\TramiteException;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Requisito;
use App\Services\Tramite\AhoraEstudiante;
use App\Services\Tramite\FlujoExpediente;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Expediente visto por el estudiante: su ruta, qué pasa ahora, sus documentos, el historial y lo que le toca hacer:
 * si está observado, reemplazar los documentos que se pidió corregir; si tiene deuda, avisar que ya pagó.
 */
class DetalleExpediente extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    public Expediente $expediente;

    /** @var array<string, \Livewire\TemporaryUploadedFile|null> código del requisito => PDF corregido */
    public array $archivos = [];

    public string $comentario = '';

    public function mount(): void
    {
        $this->authorize('view', $this->expediente);
    }

    public function updatedArchivos($archivo, string $codigo): void
    {
        $requisito = $this->requisito($codigo);

        if ($requisito === null) {
            unset($this->archivos[$codigo]);

            return;
        }

        $this->validateOnly("archivos.{$codigo}", ["archivos.{$codigo}" => ['file', 'mimes:pdf', 'max:'.($requisito->tamano_max_kb ?: 5120)]],
            [], ["archivos.{$codigo}" => mb_strtolower($requisito->nombre)]);
    }

    public function quitarArchivo(string $codigo): void
    {
        unset($this->archivos[$codigo]);
        $this->resetErrorBag("archivos.{$codigo}");
    }

    public function subsanar(FlujoExpediente $flujo): void
    {
        $this->authorize('subsanar', $this->expediente);
        $this->validate(['comentario' => ['nullable', 'string', 'max:500']]);

        // Si le pidieron documentos en físico, responde solo con un comentario
        if (array_filter($this->archivos) === [] && trim($this->comentario) === '') {
            $this->addError('archivos', 'Adjunta el documento corregido o escribe un comentario.');

            return;
        }

        try {
            $this->expediente = $flujo->subsanar($this->expediente, auth()->user(), $this->archivos, $this->comentario);
        } catch (TramiteException $e) {
            $this->dispatchBrowserEvent('toast', ['tipo' => 'error', 'mensaje' => $e->getMessage()]);

            return;
        }

        $this->reset('archivos', 'comentario');
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'success',
            'titulo' => 'Corrección enviada',
            'mensaje' => 'El área que observó tu expediente lo volverá a revisar.',
        ]);
        $this->avisarPendientes();
    }

    public function avisarPago(FlujoExpediente $flujo): void
    {
        $this->authorize('avisarPago', $this->expediente);
        $this->validate(['comentario' => ['nullable', 'string', 'max:500']]);

        try {
            $this->expediente = $flujo->avisarPago($this->expediente, auth()->user(), $this->comentario);
        } catch (TramiteException $e) {
            $this->dispatchBrowserEvent('toast', ['tipo' => 'error', 'mensaje' => $e->getMessage()]);

            return;
        }

        $this->reset('comentario');
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'success',
            'titulo' => 'Aviso enviado',
            'mensaje' => 'Contabilidad volverá a revisar tus pagos. Te avisaremos por correo si falta algo.',
        ]);
        $this->avisarPendientes();
    }

    public function render()
    {
        $this->expediente->cargarDetalle();

        return view('tramite.livewire.estudiante.detalle-expediente', [
            'observaciones' => $this->expediente->evaluaciones->where('estado', EstadoEvaluacion::Observado),
            'deuda' => $this->expediente->evaluaciones->firstWhere('estado', EstadoEvaluacion::ConDeuda),
            'requisitos' => $this->expediente->requisitosPedidos(),
            'ahora' => AhoraEstudiante::de($this->expediente),
        ]);
    }

    private function requisito(string $codigo): ?Requisito
    {
        return $this->expediente->requisitosPedidos()->firstWhere('codigo', $codigo);
    }

    /** La campana es del layout, que Livewire no vuelve a pintar (tramite.js la actualiza). */
    private function avisarPendientes(): void
    {
        $this->dispatchBrowserEvent('tramite-pendientes', [
            'total' => Expediente::esperanAlEstudiante((int) $this->expediente->id_persona)->count(),
        ]);
    }
}
