<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Exceptions\Tramite\TramiteException;
use App\Models\Tramite\Area;
use App\Models\Tramite\Evaluacion;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use App\Services\Tramite\Colas;
use App\Services\Tramite\FlujoExpediente;
use App\Services\Tramite\Texto;
use Closure;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Expediente visto por el personal, con los pasos que el usuario puede dar según su área y el estado:
 * Secretaría recibe u observa, emite, registra la firma y entrega; Coordinación y Contabilidad dan conformidad
 * u observan; Secretaría y Administración anulan. Cada paso pasa por ExpedientePolicy y FlujoExpediente.
 *
 * Los pasos que piden un texto (observar, entregar, anular) abren un formulario en la tarjeta de acciones.
 */
class DetalleExpediente extends Component
{
    use AuthorizesRequests;

    public const FORMULARIOS = ['observar-recepcion', 'observar', 'entregar', 'anular'];

    public Expediente $expediente;

    /** Formulario abierto: uno de FORMULARIOS, o null. */
    public ?string $formulario = null;

    /** Área con la que se observa, cuando el usuario evalúa por más de una. */
    public ?int $idArea = null;

    /** Observación, a quién se entrega o motivo de anulación, según el formulario. */
    public string $texto = '';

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
            fn (Expediente $e) => $e->estado === EstadoExpediente::EnEvaluacion
                ? 'Expediente recibido y derivado a '.$e->enManosDe().'.'
                : 'Expediente recibido. No requiere la evaluación de otras áreas: ya puedes emitir la constancia.');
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

    public function darConformidad(int $idArea, FlujoExpediente $flujo): void
    {
        $area = $this->areaQueEvalua($idArea);

        if ($area === null) {
            return;
        }

        $this->ejecutar(fn () => $flujo->darConformidad($this->expediente, $area, $this->usuario()),
            fn (Expediente $e) => "{$area->nombre} dio su conformidad.".($e->todasConformes() ? ' Todas las áreas están conformes: pasa a Secretaría para emitir la constancia.' : ''));
    }

    public function abrir(string $formulario, ?int $idArea = null): void
    {
        if (! in_array($formulario, self::FORMULARIOS, true)) {
            return;
        }

        $this->resetErrorBag();
        $this->formulario = $formulario;
        $this->idArea = $idArea;
        $this->texto = $formulario === 'entregar'
            ? Texto::titulo($this->expediente->persona?->nombre_completo)
            : '';
    }

    public function cerrar(): void
    {
        $this->reset('formulario', 'idArea', 'texto');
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
                $area = $this->areaQueEvalua((int) $this->idArea);
                if ($area === null) {
                    return;
                }
                $this->validarTexto('observación', 10, 1000);
                $this->ejecutar(fn () => $flujo->observar($this->expediente, $area, $usuario, $this->texto),
                    fn () => 'Observación enviada. Se avisó al estudiante por correo para que corrija.', 'warning');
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
            $this->reset('formulario', 'idArea', 'texto');
        }

        return view('tramite.livewire.personal.detalle-expediente', [
            'porEvaluar' => $this->areasPorEvaluar(),
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function usuario(): Usuario
    {
        return auth()->user();
    }

    /**
     * Áreas del usuario cuya evaluación de este expediente está pendiente.
     *
     * @return Collection<int, Area>
     */
    private function areasPorEvaluar(): Collection
    {
        return $this->expediente->evaluaciones
            ->filter(fn (Evaluacion $e) => $e->estado === EstadoEvaluacion::Pendiente && Gate::allows('evaluar', [$this->expediente, $e->area]))
            ->map->area
            ->values();
    }

    /** El área con la que el usuario evalúa, o null si ya no le toca (ver puede()). */
    private function areaQueEvalua(int $idArea): ?Area
    {
        $area = Area::query()->find($idArea);

        return $area && $this->puede('evaluar', $area) ? $area : null;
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
        $this->reset('formulario', 'idArea', 'texto');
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
            'observar' => $this->areasPorEvaluar()->contains('id_tramite_area', $this->idArea),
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

        $this->reset('formulario', 'idArea', 'texto');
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
