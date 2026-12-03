<?php

namespace App\Http\Livewire\Tramite\Estudiante;

use App\Exceptions\Tramite\TramiteException;
use App\Models\Admitido;
use App\Models\Pago;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Requisito;
use App\Models\Tramite\Tipo;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\FlujoExpediente;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Nueva solicitud del estudiante: elige la constancia, el pago ya validado por Contabilidad y adjunta
 * el PDF de cada requisito. FlujoExpediente::registrar hace las validaciones de fondo.
 */
class NuevaSolicitud extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    public ?int $idTipo = null;

    public ?int $idAdmitido = null;

    public ?int $idPago = null;

    /** @var array<string, \Livewire\TemporaryUploadedFile|null> código del requisito => PDF */
    public array $archivos = [];

    public string $comentario = '';

    /** Consultas de la petición actual: Livewire no guarda las propiedades privadas entre peticiones. */
    private ?Collection $tiposDisponibles = null;

    private ?Collection $programas = null;

    public function mount(FlujoExpediente $flujo): void
    {
        $this->authorize('create', Expediente::class);

        $this->idTipo = $this->tipos()->first()?->id_tramite_tipo;
        $this->idAdmitido = $this->admitidos()->first()?->id_admitido;
        $this->elegirPago($flujo);
    }

    public function elegirTipo(int $idTipo, FlujoExpediente $flujo): void
    {
        if (! $this->tipos()->contains('id_tramite_tipo', $idTipo)) {
            return;
        }

        $this->idTipo = $idTipo;
        // Se quitan los archivos de requisitos que esta constancia no pide
        $this->archivos = array_intersect_key($this->archivos, array_flip($this->requisitos()->pluck('codigo')->all()));
        $this->elegirPago($flujo);
        $this->resetErrorBag();
    }

    /** Revisa cada PDF apenas termina de subir. */
    public function updatedArchivos($archivo, string $codigo): void
    {
        $requisito = $this->requisitos()->firstWhere('codigo', $codigo);

        if ($requisito === null) {
            unset($this->archivos[$codigo]);

            return;
        }

        $this->validateOnly("archivos.{$codigo}", $this->reglaArchivo($requisito), [], ["archivos.{$codigo}" => mb_strtolower($requisito->nombre)]);
    }

    public function quitarArchivo(string $codigo): void
    {
        unset($this->archivos[$codigo]);
        $this->resetErrorBag("archivos.{$codigo}");
    }

    public function enviar(FlujoExpediente $flujo)
    {
        $this->authorize('create', Expediente::class);

        $tipo = $this->tipo();

        if ($tipo === null) {
            return $this->avisar('error', 'Elige el tipo de constancia.');
        }

        $reglas = ['idPago' => ['required'], 'comentario' => ['nullable', 'string', 'max:500']];
        $nombres = ['idPago' => 'pago', 'comentario' => 'comentario'];
        foreach ($this->requisitos() as $requisito) {
            $reglas["archivos.{$requisito->codigo}"] = ['required', ...$this->reglaArchivo($requisito)["archivos.{$requisito->codigo}"]];
            $nombres["archivos.{$requisito->codigo}"] = mb_strtolower($requisito->nombre);
        }
        $this->validate($reglas, ['idPago.required' => 'Elige el pago con el que pagaste esta constancia.'], $nombres);

        $estudiante = $this->estudiante();
        $admitido = $this->admitidos()->firstWhere('id_admitido', $this->idAdmitido);
        $pago = Pago::find($this->idPago);

        if ($admitido === null || $pago === null) {
            return $this->avisar('error', 'Revisa el programa y el pago elegidos.');
        }

        try {
            $expediente = $flujo->registrar($estudiante, $tipo, $admitido, $pago, $this->archivos, $this->comentario);
        } catch (TramiteException $e) {
            return $this->avisar('error', $e->getMessage());
        }

        session()->flash('toast', [
            'tipo' => 'success',
            'titulo' => 'Solicitud enviada',
            'mensaje' => "Tu número de expediente es {$expediente->codigo}. Te avisaremos por correo cómo avanza.",
        ]);

        return redirect()->route('tramite.estudiante.expediente', $expediente);
    }

    public function render(FlujoExpediente $flujo)
    {
        $tipo = $this->tipo();
        $requisitos = $this->requisitos();
        $pagos = $tipo ? $flujo->pagosDisponibles($this->estudiante(), $tipo) : collect();
        $faltan = $requisitos->reject(fn (Requisito $r) => isset($this->archivos[$r->codigo]))->pluck('nombre');

        return view('tramite.livewire.estudiante.nueva-solicitud', [
            'tipos' => $this->tipos(),
            'tipo' => $tipo,
            'requisitos' => $requisitos,
            'admitidos' => $this->admitidos(),
            'pagos' => $pagos,
            'faltan' => $faltan,
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function estudiante(): UsuarioEstudiante
    {
        return auth()->user();
    }

    /** @return Collection<int, Tipo> */
    private function tipos(): Collection
    {
        return $this->tiposDisponibles ??= Tipo::disponibles()->with('requisitos', 'areas', 'conceptoPago')->get();
    }

    private function tipo(): ?Tipo
    {
        return $this->tipos()->firstWhere('id_tramite_tipo', $this->idTipo);
    }

    /** @return Collection<int, Requisito> */
    private function requisitos(): Collection
    {
        return $this->tipo()?->requisitos ?? collect();
    }

    /** Programas del estudiante: puede pedir la constancia de cualquiera de ellos. */
    private function admitidos(): Collection
    {
        return $this->programas ??= Admitido::query()
            ->where('id_persona', $this->estudiante()->id_persona)
            ->with('programa_proceso.programa_plan.programa')
            ->orderByDesc('id_admitido')
            ->get();
    }

    /** Elige el pago más reciente que sirve para la constancia elegida. */
    private function elegirPago(FlujoExpediente $flujo): void
    {
        $tipo = $this->tipo();
        $this->idPago = $tipo ? $flujo->pagosDisponibles($this->estudiante(), $tipo)->first()?->id_pago : null;
    }

    private function reglaArchivo(Requisito $requisito): array
    {
        return ["archivos.{$requisito->codigo}" => ['file', 'mimes:pdf', 'max:'.($requisito->tamano_max_kb ?: 5120)]];
    }

    private function avisar(string $tipo, string $mensaje): void
    {
        $this->dispatchBrowserEvent('toast', ['tipo' => $tipo, 'mensaje' => $mensaje]);
    }
}
