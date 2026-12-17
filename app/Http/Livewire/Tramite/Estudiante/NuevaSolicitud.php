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
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Nueva solicitud del estudiante, en tres pasos: 1) elige la constancia; 2) el pago ya validado por Contabilidad
 * y el PDF de cada requisito; 3) revisa sus datos y la envía. FlujoExpediente::registrar hace las validaciones de fondo.
 */
class NuevaSolicitud extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    /** Paso del asistente: 1 constancia, 2 requisitos, 3 revisar y enviar. */
    public int $paso = 1;

    public ?int $idTipo = null;

    public ?int $idAdmitido = null;

    public ?int $idPago = null;

    /** @var array<string, \Livewire\TemporaryUploadedFile|null> código del requisito => PDF */
    public array $archivos = [];

    public string $comentario = '';

    /** Para qué trámite necesita la constancia (opcional): va en el informe para Dirección. */
    public string $finalidad = '';

    /** Consultas de la petición actual: Livewire no guarda las propiedades privadas entre peticiones. */
    private ?Collection $tiposDisponibles = null;

    private ?Collection $programas = null;

    /** Llega elegida la constancia de ?tipo= (desde Mis trámites), o la única que hay. */
    public function mount(FlujoExpediente $flujo, ?int $tipo = null): void
    {
        $this->authorize('create', Expediente::class);

        $tipos = $this->tipos();
        $this->idTipo = $tipos->firstWhere('id_tramite_tipo', $tipo)?->id_tramite_tipo
            ?? ($tipos->count() === 1 ? $tipos->first()->id_tramite_tipo : null);
        $this->idAdmitido = $this->admitidos()->first()?->id_admitido;
        $this->pagoMasReciente($flujo);
    }

    public function elegirTipo(int $idTipo, FlujoExpediente $flujo): void
    {
        if (! $this->tipos()->contains('id_tramite_tipo', $idTipo)) {
            return;
        }

        $this->idTipo = $idTipo;
        // Se quitan los archivos de requisitos que esta constancia no pide
        $this->archivos = array_intersect_key($this->archivos, array_flip($this->requisitos()->pluck('codigo')->all()));
        $this->pagoMasReciente($flujo);
        $this->resetErrorBag();
    }

    public function elegirPago(int $idPago, FlujoExpediente $flujo): void
    {
        $tipo = $this->tipo();

        if ($tipo && $flujo->pagosDisponibles($this->estudiante(), $tipo)->contains('id_pago', $idPago)) {
            $this->idPago = $idPago;
            $this->resetErrorBag('idPago');
        }
    }

    /** Pasa al paso siguiente si el actual está completo. */
    public function continuar(): void
    {
        if ($this->paso === 1) {
            if ($this->tipo() === null) {
                $this->addError('idTipo', 'Elige la constancia que necesitas.');

                return;
            }
            $this->paso = 2;
        } elseif ($this->paso === 2) {
            $this->validarRequisitos();
            $this->paso = 3;
        }

        $this->dispatchBrowserEvent('tramite-arriba');
    }

    public function atras(): void
    {
        $this->paso = max(1, $this->paso - 1);
        $this->resetErrorBag();
        $this->dispatchBrowserEvent('tramite-arriba');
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

        $this->validate([
            'finalidad' => ['nullable', 'string', 'max:'.FlujoExpediente::LARGO_FINALIDAD],
            'comentario' => ['nullable', 'string', 'max:500'],
        ], [], ['finalidad' => 'para qué trámite la necesitas']);

        try {
            $this->validarRequisitos();
        } catch (ValidationException $e) {
            // Lo que falta está en el paso 2: se vuelve ahí para corregirlo
            $this->paso = 2;

            throw $e;
        }

        $estudiante = $this->estudiante();
        $admitido = $this->admitidos()->firstWhere('id_admitido', $this->idAdmitido);
        $pago = Pago::find($this->idPago);

        if ($admitido === null || $pago === null) {
            return $this->avisar('error', 'Revisa el programa y el pago elegidos.');
        }

        try {
            $expediente = $flujo->registrar($estudiante, $tipo, $admitido, $pago, $this->archivos, $this->comentario, $this->finalidad);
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
        $listos = $requisitos->filter(fn (Requisito $r) => isset($this->archivos[$r->codigo]))->count();

        return view('tramite.livewire.estudiante.nueva-solicitud', [
            'tipos' => $this->tipos(),
            'tipo' => $tipo,
            'requisitos' => $requisitos,
            'admitidos' => $this->admitidos(),
            'admitido' => $this->admitidos()->firstWhere('id_admitido', $this->idAdmitido),
            'persona' => $this->estudiante()->persona,
            'pagos' => $pagos,
            'pago' => $pagos->firstWhere('id_pago', $this->idPago),
            // El pago cuenta como un requisito más
            'listos' => $listos + ($pagos->contains('id_pago', $this->idPago) ? 1 : 0),
            'total' => $requisitos->count() + 1,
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
        return $this->tiposDisponibles ??= Tipo::disponibles()->with('requisitos', 'conceptoPago')->get();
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

    /** Pago y PDF de cada requisito; con el programa si tiene más de uno. */
    private function validarRequisitos(): void
    {
        $reglas = ['idPago' => ['required'], 'idAdmitido' => ['required']];
        $nombres = ['idPago' => 'pago', 'idAdmitido' => 'programa'];
        foreach ($this->requisitos() as $requisito) {
            $reglas["archivos.{$requisito->codigo}"] = ['required', ...$this->reglaArchivo($requisito)["archivos.{$requisito->codigo}"]];
            $nombres["archivos.{$requisito->codigo}"] = mb_strtolower($requisito->nombre);
        }

        $this->validate($reglas, [
            'idPago.required' => 'Elige el pago con el que pagaste esta constancia.',
            'archivos.*.required' => 'Adjunta este documento en PDF.',
        ], $nombres);
    }

    /** Elige el pago más reciente que sirve para la constancia elegida. */
    private function pagoMasReciente(FlujoExpediente $flujo): void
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
