<?php

namespace App\Http\Livewire\Tramite\Estudiante;

use App\Enums\Tramite\EstadoExpediente;
use App\Http\Livewire\Tramite\ConPaginacion;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Tipo;
use App\Services\Tramite\AhoraEstudiante;
use App\Services\Tramite\Estudios;
use App\Services\Tramite\FlujoExpediente;
use App\Services\Tramite\Paginacion;
use App\Services\Tramite\Texto;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Mis trámites: lo que espera al estudiante, con el siguiente paso a la mano, y todas sus solicitudes. Lo que le observaron en un PDF se
 * corrige aquí mismo (RespondePedido); lo demás se resuelve en el expediente. La primera vez, lo recibe con las constancias que
 * puede pedir y cómo sigue el trámite.
 */
class MisTramites extends Component
{
    use ConPaginacion;
    use RespondePedido;

    /** El trámite que está corrigiendo. */
    public ?int $corrigiendo = null;

    protected $queryString = ['porPagina' => ['except' => Paginacion::POR_DEFECTO, 'as' => 'por_pagina']];

    /** Lo que acaba de enviar. No es público: dura solo la respuesta de ese paso. */
    protected ?AhoraEstudiante $resultado = null;

    /** Acaba de crear su cuenta (Cuenta\Confirmar): con qué correo ingresará. También dura solo la primera respuesta. */
    protected ?string $cuentaNueva = null;

    private ?Collection $esperan = null;

    public function mount(): void
    {
        $this->cuentaNueva = session('tramite-bienvenida');
    }

    public function corregir(int $expediente): void
    {
        $this->soltarRespuesta();
        $this->corrigiendo = $expediente;

        if ($this->queCorrige() === null) {
            $this->yaCambio();

            return;
        }

        $this->enfocar("espera-{$expediente}");
    }

    public function cancelar(): void
    {
        $expediente = $this->corrigiendo;
        $this->soltarRespuesta();
        $this->enfocar("espera-{$expediente}");
    }

    public function enviarCorreccion(FlujoExpediente $flujo): void
    {
        if ($expediente = $this->responder($flujo)) {
            $this->resultado = AhoraEstudiante::respondio($expediente);
            $this->enfocar('resultado');
        }
    }

    public function render(): View
    {
        $idPersona = (int) auth()->user()->id_persona;
        $esperan = $this->esperan();
        $expedientes = Expediente::query()
            ->delEstudiante($idPersona)
            ->with('tipo', 'persona', 'evaluaciones.area')
            ->orderByDesc('id_tramite_expediente')
            ->paginate($this->filasPorPagina());
        $primeraVez = $expedientes->total() === 0;

        return view('tramite.livewire.estudiante.mis-tramites', [
            // De los que esperan ya se leyó lo que les pidieron
            'expedientes' => $expedientes->through(fn (Expediente $uno) => $esperan->find($uno->getKey()) ?? $uno),
            'esperan' => $esperan,
            'resultado' => $this->resultado,
            'primeraVez' => $primeraVez,
            'cuentaNueva' => $this->cuentaNueva,
            'tipos' => $primeraVez ? Tipo::query()->disponibles()->with('conceptoPago', 'requisitos')->get() : collect(),
            'estudio' => $primeraVez && Estudios::dePersona($idPersona)->isNotEmpty(),
            'nombre' => Texto::titulo(auth()->user()->persona?->nombre),
        ]);
    }

    protected function queCorrige(): ?Expediente
    {
        $expediente = $this->corrigiendo === null ? null : $this->esperan()->find($this->corrigiendo);

        return $expediente?->estado === EstadoExpediente::Observado ? $expediente : null;
    }

    protected function cerrarFormulario(): void
    {
        $this->corrigiendo = null;
        $this->esperan = null;
    }

    /** Todos los que esperan algo de él, aunque estén en otra página de la tabla: primero lo que frena un trámite; al final, lo que ya puede recoger. */
    private function esperan(): Collection
    {
        return $this->esperan ??= Expediente::query()
            ->esperanAlEstudiante((int) auth()->user()->id_persona)
            ->conEspera()
            ->with(Expediente::DETALLE)
            ->orderBy('espera_desde')
            ->get()
            ->sortBy(fn (Expediente $expediente) => $expediente->estado === EstadoExpediente::Listo)
            ->values();
    }

    /** El foco va a la alerta que acaba de cambiar (tramite-expediente.js). */
    private function enfocar(string $alerta): void
    {
        $this->dispatchBrowserEvent('tramite-enfocar', ['id' => $alerta]);
    }
}
