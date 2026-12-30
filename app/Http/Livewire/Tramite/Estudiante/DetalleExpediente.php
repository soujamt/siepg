<?php

namespace App\Http\Livewire\Tramite\Estudiante;

use App\Enums\Tramite\AccionMovimiento;
use App\Enums\Tramite\EstadoExpediente;
use App\Exceptions\Tramite\TramiteException;
use App\Models\Pago;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Movimiento;
use App\Services\Tramite\AhoraEstudiante;
use App\Services\Tramite\FlujoExpediente;
use App\Services\Tramite\PagosDeEnsenanza;
use App\Services\Tramite\Pedido;
use App\Services\Tramite\Situacion;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Un expediente visto por su estudiante: por dónde va, qué oficina lo tiene y, si espera algo de él, cómo resolverlo ahí mismo: corregir
 * lo observado, avisar que entregó los documentos en físico o que ya pagó.
 */
class DetalleExpediente extends Component
{
    use AuthorizesRequests;
    use RespondePedido;

    /** Formulario => habilidad que lo permite. */
    private const FORMULARIOS = ['corregir' => 'subsanar', 'pague' => 'avisarPago'];

    public Expediente $expediente;

    /** El que está abierto; vacío si ninguno. */
    public string $formulario = '';

    /** Lo que acaba de enviar. No es público: dura solo la respuesta de ese paso y después se ve el estado de siempre. */
    protected ?AhoraEstudiante $resultado = null;

    /** Viene de enviar la solicitud: en la ruta se la ve llegar a Secretaría. */
    protected bool $avanza = false;

    public function mount(): void
    {
        $this->authorize('view', $this->expediente);
        $this->avanza = session()->has('tramite-enviada');
    }

    public function abrir(string $formulario): void
    {
        $this->soltarRespuesta();

        if (! Gate::allows(self::FORMULARIOS[$formulario] ?? 'ninguna', $this->expediente)) {
            $this->yaCambio();

            return;
        }

        $this->formulario = $formulario;
        $this->enfocar();
    }

    public function cancelar(): void
    {
        $this->soltarRespuesta();
        $this->enfocar();
    }

    /** Los documentos corregidos, los que ya entregó en físico o las dos cosas (RespondePedido). */
    public function enviarCorreccion(FlujoExpediente $flujo): void
    {
        if ($expediente = $this->responder($flujo)) {
            $this->mostrar($expediente);
        }
    }

    public function avisarPago(FlujoExpediente $flujo): void
    {
        if (! Gate::allows('avisarPago', $this->expediente->refresh())) {
            $this->yaCambio();

            return;
        }

        $this->validate(['comentario' => ['nullable', 'string', 'max:500']]);

        try {
            $expediente = $flujo->avisarPago($this->expediente, auth()->user(), $this->comentario);
        } catch (TramiteException $e) {
            $this->dispatchBrowserEvent('toast', ['tipo' => 'error', 'mensaje' => $e->getMessage()]);

            return;
        }

        $this->soltarRespuesta();
        $this->avisarPendientes();
        $this->mostrar($expediente);
    }

    public function render(): View
    {
        $this->expediente->cargarDetalle();
        $parte = $this->parte();

        return view('tramite.livewire.estudiante.detalle-expediente', [
            'situacion' => Situacion::paraEstudiante($this->expediente),
            'ahora' => $this->resultado ?? AhoraEstudiante::de($this->expediente),
            'reciente' => $this->resultado !== null,
            'avanza' => $this->avanza,
            'parte' => $parte,
            'pedido' => $parte === 'observado' ? Pedido::de($this->expediente) : null,
            'pagos' => $parte === 'pague' ? $this->pagosDesdeLaDeuda() : collect(),
            'ultimo' => $this->expediente->movimientos->last(),
        ]);
    }

    protected function queCorrige(): ?Expediente
    {
        return $this->expediente->loadMissing(Expediente::DETALLE);
    }

    protected function cerrarFormulario(): void
    {
        $this->formulario = '';
        $this->expediente->refresh();
    }

    /** Lo que va en el pie de la ruta: una vista de livewire/estudiante/ahora. */
    private function parte(): string
    {
        return match (true) {
            $this->resultado !== null => 'ahora',
            $this->formulario === 'pague' && Gate::allows('avisarPago', $this->expediente) => 'pague',
            default => match ($this->expediente->estado) {
                EstadoExpediente::Observado => 'observado',
                EstadoExpediente::ConDeuda => 'deuda',
                EstadoExpediente::Listo => 'lista',
                EstadoExpediente::Anulado => 'anulada',
                default => 'ahora',
            },
        };
    }

    /** @return Collection<int, Pago> los pagos de enseñanza que registró desde que Contabilidad le informó el saldo */
    private function pagosDesdeLaDeuda(): Collection
    {
        $informado = $this->expediente->movimientos->last(fn (Movimiento $movimiento) => $movimiento->accion === AccionMovimiento::ConDeuda);

        return $informado ? PagosDeEnsenanza::de($this->expediente)->registradosDesde($informado->created_at) : collect();
    }

    private function mostrar(Expediente $expediente): void
    {
        $this->expediente = $expediente->cargarDetalle();
        $this->resultado = AhoraEstudiante::respondio($this->expediente);
        $this->enfocar();
    }

    /** El foco va a la alerta que acaba de cambiar (tramite-expediente.js). */
    private function enfocar(): void
    {
        $this->dispatchBrowserEvent('tramite-enfocar');
    }
}
