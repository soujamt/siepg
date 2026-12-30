<?php

namespace App\Http\Livewire\Tramite\Estudiante;

use App\Exceptions\Tramite\TramiteException;
use App\Models\Pago;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\ProgramaDeclarado;
use App\Models\Tramite\Requisito;
use App\Models\Tramite\Tipo;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\Estudios;
use App\Services\Tramite\FlujoExpediente;
use App\Services\Tramite\ListaDeCodigos;
use App\Services\Tramite\ProgramasDeLaEscuela;
use App\Services\Tramite\Texto;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Nueva solicitud del estudiante, en tres pasos: 1) elige la constancia; 2) el pago ya validado por Contabilidad y el PDF de cada
 * requisito; 3) revisa sus datos y la envía. En cada paso dice qué falta para seguir, y «Continuar» espera a que esté todo.
 * FlujoExpediente::registrar hace las validaciones de fondo.
 *
 * La constancia es de uno de sus programas (Estudios). Si la necesita de uno que llevó antes de SIEPG, lo agrega en el paso 2 y se guarda
 * con la solicitud.
 */
class NuevaSolicitud extends Component
{
    use AdjuntaPdf;
    use AuthorizesRequests;

    /** Paso del asistente: 1 constancia, 2 requisitos, 3 revisar y enviar. */
    public int $paso = 1;

    public ?int $idTipo = null;

    /** El programa del que la pide: Estudios::clave() de uno suyo, u OTRO. */
    public string $programa = '';

    /** Lleva uno solo y quiere cambiarlo: se abre la pregunta. */
    public bool $cambiaPrograma = false;

    /** @var array{programa: string, ingreso: string, codigo: string} el que llevó antes y no está en su cuenta */
    public array $otro = ['programa' => '', 'ingreso' => '', 'codigo' => ''];

    public ?int $idPago = null;

    public string $comentario = '';

    /** Para qué trámite necesita la constancia (opcional): va en el informe para Dirección. */
    public string $finalidad = '';

    /** Lo que vale «Otro que llevé antes». */
    public const OTRO = 'otro';

    /** Consultas de la petición actual: Livewire no guarda las propiedades privadas entre peticiones. */
    private ?Collection $tiposDisponibles = null;

    /** @var Collection<int, Estudios>|null */
    private ?Collection $programas = null;

    /** @var array<int, Collection<int, Pago>> constancia => los pagos que le sirven */
    private array $pagosPorTipo = [];

    /** Llega elegida la constancia de ?tipo= (desde Mis trámites), o la única que hay; con ?programa=otro, para agregar el que llevó antes. */
    public function mount(?int $tipo = null, bool $agrega = false): void
    {
        $this->authorize('create', Expediente::class);
        $this->programa = $agrega ? self::OTRO : '';

        $tipos = $this->tipos();
        $this->idTipo = $tipos->firstWhere('id_tramite_tipo', $tipo)?->id_tramite_tipo
            ?? ($tipos->count() === 1 ? $tipos->first()->id_tramite_tipo : null);
    }

    public function elegirTipo(int $idTipo): void
    {
        if (! $this->tipos()->contains('id_tramite_tipo', $idTipo)) {
            return;
        }

        $this->idTipo = $idTipo;
        // Lo que ya adjuntó sirve para la nueva, si también lo pide
        $pide = array_flip($this->porAdjuntar()->pluck('codigo')->all());
        $this->archivos = array_intersect_key($this->archivos, $pide);
        $this->problemas = array_intersect_key($this->problemas, $pide);
        $this->resetErrorBag();
    }

    /** Tiene un solo programa en su cuenta y la necesita de otro. */
    public function deOtroPrograma(): void
    {
        $this->cambiaPrograma = true;
        $this->programa = self::OTRO;
        $this->dispatchBrowserEvent('tramite-enfocar', ['id' => 'programa-titulo']);
    }

    /** Pasa al paso siguiente si el actual está completo. */
    public function continuar(): void
    {
        $this->asegurarEleccion();

        if ($this->paso >= 3 || ! $this->completo($this->paso)) {
            return;
        }

        if ($this->paso === 2 && $this->programa === self::OTRO) {
            $this->otro['codigo'] = trim((string) ($this->otro['codigo'] ?? ''));
            $this->validate(['otro.codigo' => ['nullable', 'regex:'.ListaDeCodigos::FORMATO]], ['otro.codigo.regex' => ListaDeCodigos::MAL_ESCRITO]);
        }

        $this->irA($this->paso + 1);
    }

    public function atras(): void
    {
        $this->resetErrorBag();
        $this->irA(max(1, $this->paso - 1));
    }

    public function enviar(FlujoExpediente $flujo)
    {
        $this->authorize('create', Expediente::class);
        $this->validate([
            'finalidad' => ['nullable', 'string', 'max:'.FlujoExpediente::LARGO_FINALIDAD],
            'comentario' => ['nullable', 'string', 'max:500'],
        ], [], ['finalidad' => 'para qué trámite la necesitas']);

        // Pudo cambiar mientras la revisaba: la Escuela dejó de ofrecer la constancia, o usó ese pago en otra pestaña
        $pago = $this->idPago;
        $this->asegurarEleccion();

        if (! $this->completo(1)) {
            $this->avisar('warning', 'Esa constancia ya no se puede pedir en línea.');
            $this->irA(1);

            return;
        }

        if (! $this->completo(2) || $this->idPago !== $pago) {
            $this->avisar('warning', 'Algo cambió desde que la llenaste. Revisa este paso antes de enviarla.');
            $this->irA(2);

            return;
        }

        try {
            $expediente = $flujo->registrar($this->estudiante(), $this->tipo(), $this->estudios(), $this->pago(), $this->archivos, $this->comentario, $this->finalidad);
        } catch (TramiteException $e) {
            $this->avisar('error', $e->getMessage());

            return;
        }

        // En el expediente se ve a la solicitud llegar a Secretaría
        session()->flash('tramite-enviada', true);

        return redirect()->route('tramite.estudiante.expediente', $expediente);
    }

    public function render(FlujoExpediente $flujo): View
    {
        $this->asegurarEleccion();
        $tipo = $this->tipo();

        return view('tramite.livewire.estudiante.nueva-solicitud', [
            'noPuede' => match (true) {
                $this->programas()->isEmpty() && $this->programa !== self::OTRO => 'no-admitido',
                $this->tipos()->isEmpty() => 'sin-constancias',
                default => null,
            },
            'tipos' => $this->tipos(),
            'tipo' => $tipo,
            'requisitos' => $this->porAdjuntar(),
            'programas' => $this->programas(),
            'estudios' => $this->estudios(),
            'eligePrograma' => $this->pregunta(),
            'deLaEscuela' => $this->paso === 2 && $this->programa === self::OTRO ? ProgramasDeLaEscuela::nombres() : [],
            'repetido' => $this->repetido(),
            'persona' => $this->estudiante()->persona,
            'pagos' => $this->pagos(),
            'pago' => $this->pago(),
            // Registró uno que todavía no puede usar: no se le pide que pague otra vez
            'enEspera' => $tipo && $this->pago() === null ? $flujo->pagoSinPoderUsar($this->estudiante(), $tipo) : null,
            'completo' => $this->completo($this->paso),
            'cuenta' => $this->paso === 2 ? $this->cuenta() : null,
            'falta' => $this->paso === 2 ? $this->loQueFalta() : '',
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    /** @return Collection<int, Requisito> */
    protected function porAdjuntar(): Collection
    {
        return $this->tipo()?->requisitos ?? collect();
    }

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

    /** @return Collection<int, Estudios> los de su cuenta: puede pedir la constancia de cualquiera */
    private function programas(): Collection
    {
        return $this->programas ??= Estudios::dePersona((int) $this->estudiante()->id_persona);
    }

    /** El elegido; el que agrega, todavía sin guardar. Null si falta elegirlo. */
    private function estudios(): ?Estudios
    {
        if ($this->programa !== self::OTRO) {
            return $this->programas()->first(fn (Estudios $uno) => $uno->clave() === $this->programa);
        }

        $ingreso = (string) ($this->otro['ingreso'] ?? '');
        $anio = ProgramasDeLaEscuela::anio($ingreso);
        $programa = isset(ProgramasDeLaEscuela::ingresos()[$ingreso]) ? ProgramasDeLaEscuela::elegido($this->otro['programa'] ?? '', $anio) : null;

        return $programa === null ? null : Estudios::deDeclarado((new ProgramaDeclarado([
            'id_persona' => $this->estudiante()->id_persona,
            'id_programa' => $programa->id_programa,
            'anio' => $anio,
            'codigo' => mb_strtoupper(trim((string) ($this->otro['codigo'] ?? ''))) ?: null,
        ]))->setRelation('programa', $programa));
    }

    /** El que quiere agregar ya está en su cuenta. */
    private function repetido(): bool
    {
        $otro = (int) ($this->otro['programa'] ?? 0);

        return $this->programa === self::OTRO && $otro > 0
            && $this->programas()->contains(fn (Estudios $uno) => ProgramasDeLaEscuela::mismo($uno->programa?->id_programa, $otro));
    }

    /** ¿Se le pregunta de qué programa? Con uno solo se da por hecho, salvo que diga que es de otro. */
    private function pregunta(): bool
    {
        return $this->programas()->count() > 1 || $this->cambiaPrograma || $this->programa === self::OTRO;
    }

    /** @return Collection<int, Pago> los que sirven para la constancia elegida, del más reciente al más antiguo */
    private function pagos(): Collection
    {
        $tipo = $this->tipo();

        return $tipo === null ? collect()
            : $this->pagosPorTipo[$tipo->getKey()] ??= app(FlujoExpediente::class)->pagosDisponibles($this->estudiante(), $tipo);
    }

    private function pago(): ?Pago
    {
        return $this->pagos()->firstWhere('id_pago', $this->idPago);
    }

    /** Mientras no elija otro, el programa que lleva ahora y su pago más reciente. */
    private function asegurarEleccion(): void
    {
        if ($this->programa !== self::OTRO) {
            $this->programa = (string) ($this->estudios() ?? $this->programas()->first())?->clave();
        }

        $this->idPago = ($this->pago() ?? $this->pagos()->first())?->id_pago;
    }

    private function completo(int $paso): bool
    {
        return match ($paso) {
            1 => $this->tipo() !== null,
            default => $this->tipo() !== null && $this->pago() !== null && $this->programaElegido() && $this->sinAdjuntar()->isEmpty(),
        };
    }

    private function programaElegido(): bool
    {
        return $this->estudios() !== null && ! $this->repetido();
    }

    /** "elige tu programa y el año en que ingresaste y adjunta tu récord académico": lo que dice junto a «Continuar». */
    private function loQueFalta(): string
    {
        $del = array_filter([
            blank($this->otro['programa'] ?? '') || $this->repetido() ? 'tu programa' : '',
            blank($this->otro['ingreso'] ?? '') ? 'el año en que ingresaste' : '',
        ]);

        return Texto::enumerar(array_filter([
            $this->programaElegido() ? '' : 'elige '.($del === [] ? 'tu programa' : Texto::enumerar($del)),
            $this->loQueFaltaAdjuntar(),
        ]));
    }

    /**
     * Lo que ya está de lo que pide la constancia, para la cuenta del paso 2: el programa (si tiene que elegirlo), el pago y cada documento.
     *
     * @return array{partes: list<bool>, falta: string} "falta el récord académico", "el récord académico pesa demasiado"
     */
    private function cuenta(): array
    {
        [$malos, $faltan] = $this->sinAdjuntar()->partition(fn (Requisito $requisito) => isset($this->problemas[$requisito->codigo]));

        return [
            'partes' => array_merge(
                $this->pregunta() ? [$this->programaElegido()] : [],
                [$this->pago() !== null],
                $this->porAdjuntar()->map(fn (Requisito $requisito) => isset($this->archivos[$requisito->codigo]))->all(),
            ),
            'falta' => implode(' · ', array_filter([
                $this->programaElegido() ? '' : 'falta tu programa',
                $faltan->isEmpty() ? '' : ($faltan->count() > 1 ? 'faltan ' : 'falta ').Texto::enumerar($faltan->map(fn (Requisito $r) => Texto::conArticulo($r->nombre))),
                ...$malos->map(fn (Requisito $r) => Texto::conArticulo($r->nombre).' '.$this->problemas[$r->codigo]['corto'])->all(),
            ])),
        ];
    }

    private function irA(int $paso): void
    {
        $this->paso = $paso;
        // El foco va al título del paso (tramite-expediente.js)
        $this->dispatchBrowserEvent('tramite-enfocar', ['id' => 'paso-titulo', 'arriba' => true]);
    }

    private function avisar(string $tipo, string $mensaje): void
    {
        $this->dispatchBrowserEvent('toast', ['tipo' => $tipo, 'mensaje' => $mensaje]);
    }
}
