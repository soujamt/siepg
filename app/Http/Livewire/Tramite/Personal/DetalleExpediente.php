<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Enums\Tramite\EstadoExpediente;
use App\Exceptions\Tramite\TramiteException;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use App\Services\Tramite\Colas;
use App\Services\Tramite\FlujoExpediente;
use App\Services\Tramite\Texto;
use Closure;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Expediente visto por el personal, con los pasos que el usuario puede dar según su área y la etapa:
 * Secretaría recibe u observa, emite, registra la firma y entrega; Coordinación aprueba u observa y hace
 * el informe; Contabilidad marca sin deuda o con deuda; Secretaría y Administración anulan.
 * Cada paso pasa por ExpedientePolicy y FlujoExpediente.
 *
 * Los pasos que piden datos (observar, con deuda, entregar, anular) abren un formulario en la tarjeta de acciones.
 */
class DetalleExpediente extends Component
{
    use AuthorizesRequests;

    public const FORMULARIOS = ['observar-recepcion', 'observar', 'con-deuda', 'entregar', 'anular'];

    public Expediente $expediente;

    /** Formulario abierto: uno de FORMULARIOS, o null. */
    public ?string $formulario = null;

    /** Observación, detalle de la deuda, a quién se entrega o motivo de anulación, según el formulario. */
    public string $texto = '';

    /** Saldo pendiente, en el formulario de deuda. Texto: llega tal como se escribe. */
    public string $monto = '';

    public function mount(): void
    {
        $this->authorize('view', $this->expediente);
    }

    public function recibir(FlujoExpediente $flujo): void
    {
        if (! $this->puede('recibir')) {
            return;
        }

        $this->ejecutar(fn () => $flujo->recibir($this->expediente, $this->usuario()),
            fn (Expediente $e) => 'Expediente recibido y enviado a '.$e->enManosDe().'.');
    }

    /** No se llama "emitir": en Livewire 2, $wire.emit* se reserva para los eventos. */
    public function generarConstancia(FlujoExpediente $flujo): void
    {
        if (! $this->puede('emitir')) {
            return;
        }

        $this->ejecutar(fn () => $flujo->emitir($this->expediente, $this->usuario()),
            fn (Expediente $e) => "Se generó la constancia N° {$e->constancia->numero}. Imprímela y llévala a firma del director.");
    }

    public function firmar(FlujoExpediente $flujo): void
    {
        if (! $this->puede('firmar')) {
            return;
        }

        $this->ejecutar(fn () => $flujo->firmar($this->expediente, $this->usuario()),
            fn () => 'Firma registrada. Se avisó al estudiante por correo que puede recogerla.');
    }

    public function aprobar(FlujoExpediente $flujo): void
    {
        if (! $this->puede('revisar')) {
            return;
        }

        $this->ejecutar(fn () => $flujo->aprobar($this->expediente, $this->usuario()),
            fn (Expediente $e) => 'Revisión académica aprobada. Pasó a '.$e->enManosDe().' para la revisión de pagos.');
    }

    public function sinDeuda(FlujoExpediente $flujo): void
    {
        if (! $this->puede('revisarPagos')) {
            return;
        }

        $this->ejecutar(fn () => $flujo->sinDeuda($this->expediente, $this->usuario()),
            fn (Expediente $e) => 'Revisión de pagos: sin deuda. Pasó a '.$e->enManosDe().' para el informe.');
    }

    public function informar(FlujoExpediente $flujo): void
    {
        if (! $this->puede('informar')) {
            return;
        }

        $this->ejecutar(fn () => $flujo->informar($this->expediente, $this->usuario()),
            fn () => 'Informe hecho. Pasó a Secretaría para emitir la constancia.');
    }

    public function abrir(string $formulario): void
    {
        if (! in_array($formulario, self::FORMULARIOS, true)) {
            return;
        }

        $this->resetErrorBag();
        $this->formulario = $formulario;
        $this->monto = '';
        $this->texto = $formulario === 'entregar'
            ? Texto::titulo($this->expediente->persona?->nombre_completo)
            : '';
    }

    public function cerrar(): void
    {
        $this->reset('formulario', 'texto', 'monto');
        $this->resetErrorBag();
    }

    /** Envía el formulario abierto. */
    public function enviar(FlujoExpediente $flujo): void
    {
        $usuario = $this->usuario();

        switch ($this->formulario) {
            case 'observar-recepcion':
                if (! $this->puede('recibir')) {
                    return;
                }
                $this->validarTexto('observación', 10, 1000);
                $this->ejecutar(fn () => $flujo->observarRecepcion($this->expediente, $usuario, $this->texto),
                    fn () => 'Observación enviada. Se avisó al estudiante por correo para que corrija.', 'warning');
                break;

            case 'observar':
                if (! $this->puede('revisar')) {
                    return;
                }
                $this->validarTexto('observación', 10, 1000);
                $this->ejecutar(fn () => $flujo->observar($this->expediente, $usuario, $this->texto),
                    fn () => 'Observación enviada. Se avisó al estudiante por correo para que corrija.', 'warning');
                break;

            case 'con-deuda':
                if (! $this->puede('revisarPagos')) {
                    return;
                }
                $this->monto = str_replace(',', '.', trim($this->monto));
                $this->validate([
                    'monto' => ['required', 'numeric', 'gt:0', 'lt:100000'],
                    'texto' => ['required', 'string', 'min:10', 'max:1000'],
                ], [], ['monto' => 'saldo pendiente', 'texto' => 'detalle de la deuda']);
                $this->ejecutar(fn () => $flujo->conDeuda($this->expediente, $usuario, (float) $this->monto, $this->texto),
                    fn () => 'Deuda registrada. Se avisó al estudiante por correo; el expediente espera su pago.', 'warning');
                break;

            case 'entregar':
                if (! $this->puede('entregar')) {
                    return;
                }
                $this->validarTexto('nombre de quien recibe', 3, 150);
                $this->ejecutar(fn () => $flujo->entregar($this->expediente, $usuario, $this->texto),
                    fn () => 'Constancia entregada. El expediente quedó finalizado.');
                break;

            case 'anular':
                if (! $this->puede('anular')) {
                    return;
                }
                $this->validarTexto('motivo', 10, 500);
                $this->ejecutar(fn () => $flujo->anular($this->expediente, $usuario, $this->texto),
                    fn () => 'Expediente anulado. Se avisó al estudiante por correo.', 'warning');
                break;
        }
    }

    public function render()
    {
        $this->expediente->cargarDetalle();

        // Si el formulario abierto ya no aplica (otro usuario avanzó el expediente), se cierra
        if ($this->formulario !== null && ! $this->formularioDisponible()) {
            $this->reset('formulario', 'texto', 'monto');
        }

        return view('tramite.livewire.personal.detalle-expediente');
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function usuario(): Usuario
    {
        return auth()->user();
    }

    /**
     * ¿Puede dar el paso ahora? Si no, lo más común es que otro usuario avanzó el expediente mientras
     * este tenía la página abierta: en vez de un error 403, avisa y muestra el estado actual.
     */
    private function puede(string $paso, mixed ...$argumentos): bool
    {
        if (Gate::allows($paso, [$this->expediente, ...$argumentos])) {
            return true;
        }

        $this->expediente->refresh();
        $this->reset('formulario', 'texto', 'monto');
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'warning',
            'mensaje' => 'Ya no puedes dar ese paso: el expediente cambió mientras lo veías. Revisa su estado actual.',
        ]);
        $this->avisarPendientes();

        return false;
    }

    private function formularioDisponible(): bool
    {
        return match ($this->formulario) {
            'observar-recepcion' => Gate::allows('recibir', $this->expediente),
            'observar' => Gate::allows('revisar', $this->expediente),
            'con-deuda' => Gate::allows('revisarPagos', $this->expediente) && $this->expediente->estado === EstadoExpediente::RevisionPagos,
            'entregar' => Gate::allows('entregar', $this->expediente),
            'anular' => Gate::allows('anular', $this->expediente),
            default => false,
        };
    }

    private function validarTexto(string $nombre, int $minimo, int $maximo): void
    {
        $this->validate(['texto' => ['required', 'string', "min:{$minimo}", "max:{$maximo}"]], [], ['texto' => $nombre]);
    }

    /**
     * Da el paso y avisa el resultado. Si FlujoExpediente lo rechaza (por ejemplo, otro usuario ya lo avanzó),
     * muestra el motivo y vuelve a cargar el expediente.
     *
     * @param  Closure(): Expediente  $paso
     * @param  Closure(Expediente): string  $mensaje
     */
    private function ejecutar(Closure $paso, Closure $mensaje, string $tipo = 'success'): void
    {
        try {
            $this->expediente = $paso()->cargarDetalle();
        } catch (TramiteException $e) {
            $this->expediente->refresh();
            $this->dispatchBrowserEvent('toast', ['tipo' => 'error', 'mensaje' => $e->getMessage()]);
            $this->avisarPendientes();

            return;
        }

        $this->reset('formulario', 'texto', 'monto');
        $this->dispatchBrowserEvent('toast', ['tipo' => $tipo, 'mensaje' => $mensaje($this->expediente)]);
        $this->avisarPendientes();
    }

    /**
     * El menú y la campana son del layout, que Livewire no vuelve a pintar: tras cada paso se les manda
     * cuántos pendientes quedan (tramite.js los actualiza con el evento tramite-pendientes).
     */
    private function avisarPendientes(): void
    {
        $bandejas = app(Colas::class)->porBandeja($this->usuario());

        $this->dispatchBrowserEvent('tramite-pendientes', ['bandejas' => $bandejas, 'total' => array_sum($bandejas)]);
    }
}
