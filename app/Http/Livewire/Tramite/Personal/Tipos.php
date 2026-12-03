<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Models\ConceptoPago;
use App\Models\Tramite\Area;
use App\Models\Tramite\Requisito;
use App\Models\Tramite\Tipo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Mantenedor de tipos de constancia, solo para Administración (TipoPolicy).
 *
 * Cada tipo tiene su concepto de pago de SIEPG (de ahí sale el costo), los requisitos que adjunta el estudiante
 * y las áreas que lo evalúan. No se borra: el que ya no se ofrece se desactiva. El orden de la lista es el que
 * ven los estudiantes al elegir. Los cambios valen para las solicitudes nuevas; las que ya están en trámite
 * conservan sus documentos (Expediente::requisitosPedidos).
 */
class Tipos extends Component
{
    use AuthorizesRequests;

    /** Requisitos que se marcan al crear un tipo: los que piden todas las constancias. */
    private const REQUISITOS_COMUNES = ['solicitud', 'record'];

    /** Tipo que se edita en el modal; null para uno nuevo. */
    public ?int $idTipo = null;

    public string $nombre = '';

    /** Solo al crear; si se deja vacío, se toma del nombre. */
    public string $codigo = '';

    public string $descripcion = '';

    /** id_concepto_pago, o null. Sin tipo de dato: llega como texto desde select2. */
    public $idConceptoPago = null;

    /** @var list<string> ids de tramite_requisito marcados */
    public array $requisitos = [];

    /** @var list<string> ids de tramite_area marcadas */
    public array $areas = [];

    public bool $activo = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Tipo::class);
    }

    public function hydrate(): void
    {
        $this->authorize('viewAny', Tipo::class);
    }

    public function nuevo(): void
    {
        $this->authorize('create', Tipo::class);

        $this->limpiarFormulario();
        $this->requisitos = Requisito::query()->activos()->whereIn('codigo', self::REQUISITOS_COMUNES)
            ->orderBy('id_tramite_requisito')->pluck('id_tramite_requisito')->map(fn ($id) => (string) $id)->all();
        $this->dispatchBrowserEvent('modal', ['id' => 'modalTipo', 'accion' => 'abrir']);
    }

    public function editar(int $idTipo): void
    {
        $tipo = Tipo::query()->with('requisitos', 'areas')->findOrFail($idTipo);
        $this->authorize('update', $tipo);

        $this->limpiarFormulario();
        $this->idTipo = $tipo->id_tramite_tipo;
        $this->nombre = $tipo->nombre;
        $this->codigo = $tipo->codigo;
        $this->descripcion = (string) $tipo->descripcion;
        $this->idConceptoPago = $tipo->id_concepto_pago !== null ? (string) $tipo->id_concepto_pago : null;
        $this->requisitos = $tipo->requisitos->pluck('id_tramite_requisito')->map(fn ($id) => (string) $id)->all();
        $this->areas = $tipo->areas->pluck('id_tramite_area')->map(fn ($id) => (string) $id)->all();
        $this->activo = $tipo->activo;
        $this->dispatchBrowserEvent('modal', ['id' => 'modalTipo', 'accion' => 'abrir']);
    }

    /** El select del concepto sí va al servidor (para avisar si otro tipo lo usa): de paso, quita su error. */
    public function updatedIdConceptoPago(): void
    {
        $this->resetErrorBag('idConceptoPago');
    }

    public function guardar(): void
    {
        $tipo = $this->idTipo !== null ? Tipo::query()->findOrFail($this->idTipo) : null;
        $tipo ? $this->authorize('update', $tipo) : $this->authorize('create', Tipo::class);

        $this->nombre = trim($this->nombre);
        $this->descripcion = trim($this->descripcion);
        $this->codigo = $tipo ? $tipo->codigo : trim($this->codigo);

        if ($tipo === null && $this->codigo === '' && $this->nombre !== '') {
            $this->codigo = self::codigoDesde($this->nombre);
        }

        $this->validate($this->reglas($tipo), $this->mensajes(), [
            'nombre' => 'nombre',
            'codigo' => 'código',
            'descripcion' => 'descripción',
            'idConceptoPago' => 'concepto de pago',
            'requisitos' => 'requisitos',
            'areas' => 'áreas que la evalúan',
        ]);

        $tipo = DB::transaction(function () use ($tipo) {
            $tipo ??= new Tipo(['codigo' => $this->codigo, 'orden' => (int) Tipo::query()->max('orden') + 1]);
            $tipo->fill([
                'nombre' => $this->nombre,
                'descripcion' => $this->descripcion !== '' ? $this->descripcion : null,
                'id_concepto_pago' => filled($this->idConceptoPago) ? (int) $this->idConceptoPago : null,
                'activo' => $this->activo,
            ])->save();

            // Se piden en el orden del catálogo de requisitos
            $tipo->requisitos()->sync(collect($this->requisitos)->map(fn ($id) => (int) $id)->sort()->values()
                ->mapWithKeys(fn (int $id, int $i) => [$id => ['orden' => $i + 1]])->all());
            $tipo->areas()->sync(array_map('intval', $this->areas));

            return $tipo;
        });

        $this->dispatchBrowserEvent('modal', ['id' => 'modalTipo', 'accion' => 'cerrar']);
        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'success',
            'mensaje' => "Se guardó la {$tipo->nombre}.".($tipo->activo ? '' : ' Queda sin publicar: los estudiantes aún no pueden pedirla.'),
        ]);
        $this->limpiarFormulario();
    }

    /** Publica o retira el tipo: los estudiantes solo pueden pedir los activos. */
    public function cambiarEstado(int $idTipo): void
    {
        // Lo que falta para publicarlo se revisa con el tipo bloqueado, en la misma transacción que lo cambia
        [$tipo, $falta] = DB::transaction(function () use ($idTipo) {
            $tipo = Tipo::query()->with('conceptoPago')->lockForUpdate()->findOrFail($idTipo);
            $this->authorize('update', $tipo);

            if (! $tipo->activo && ($falta = $tipo->faltaParaActivar()) !== []) {
                return [$tipo, $falta];
            }

            $tipo->update(['activo' => ! $tipo->activo]);

            return [$tipo, []];
        });

        if ($falta !== []) {
            $this->dispatchBrowserEvent('toast', [
                'tipo' => 'warning',
                'mensaje' => "Para que los estudiantes puedan pedir la {$tipo->nombre} falta ".self::enumerar($falta).'.',
            ]);

            return;
        }

        $this->dispatchBrowserEvent('toast', [
            'tipo' => 'success',
            'mensaje' => $tipo->activo
                ? "Los estudiantes ya pueden pedir la {$tipo->nombre}."
                : "Los estudiantes ya no pueden pedir la {$tipo->nombre}."
                    .($tipo->expedientes()->abiertos()->exists() ? ' Las solicitudes en trámite siguen su curso.' : ''),
        ]);
    }

    /** Sube (-1) o baja (+1) el tipo en la lista que ven los estudiantes. */
    public function mover(int $idTipo, int $paso): void
    {
        // Se lee el orden con las filas bloqueadas: dos clics seguidos no dejan dos tipos con el mismo número
        DB::transaction(function () use ($idTipo, $paso) {
            $tipos = Tipo::query()->orderBy('orden')->orderBy('id_tramite_tipo')->lockForUpdate()->get()->values();
            $posicion = $tipos->search(fn (Tipo $tipo) => $tipo->id_tramite_tipo === $idTipo);

            if ($posicion === false) {
                return;
            }

            $this->authorize('update', $tipos[$posicion]);
            $destino = $posicion + ($paso < 0 ? -1 : 1);

            if (! $tipos->has($destino)) {
                return;
            }

            $orden = $tipos->all();
            [$orden[$posicion], $orden[$destino]] = [$orden[$destino], $orden[$posicion]];

            foreach (array_values($orden) as $i => $tipo) {
                if ($tipo->orden !== $i + 1) {
                    $tipo->update(['orden' => $i + 1]);
                }
            }
        });
    }

    public function render()
    {
        return view('tramite.livewire.personal.tipos', [
            'tipos' => Tipo::query()
                ->with('conceptoPago', 'requisitos', 'areas')
                ->withCount(['expedientes', 'expedientes as en_tramite_count' => fn (Builder $q) => $q->abiertos()])
                ->orderBy('orden')->orderBy('id_tramite_tipo')
                ->get(),
            // Los activos, más los que ya usa algún tipo aunque los hayan desactivado en SIEPG
            'conceptos' => ConceptoPago::query()
                ->where('concepto_pago_estado', 1)
                ->orWhereIn('id_concepto_pago', Tipo::query()->whereNotNull('id_concepto_pago')->select('id_concepto_pago'))
                ->orderBy('concepto_pago')
                ->get(),
            'catalogoRequisitos' => Requisito::query()->activos()->orderBy('id_tramite_requisito')->get(),
            'catalogoAreas' => Area::query()->evaluadoras()->activas()->orderBy('id_tramite_area')->get(),
            'compartenConcepto' => filled($this->idConceptoPago)
                ? Tipo::query()->where('id_concepto_pago', (int) $this->idConceptoPago)
                    ->when($this->idTipo, fn (Builder $q, int $id) => $q->whereKeyNot($id))
                    ->pluck('nombre')->all()
                : [],
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function reglas(?Tipo $tipo): array
    {
        return [
            'nombre' => ['required', 'string', 'max:150', Rule::unique('tramite_tipo', 'nombre')->ignore($tipo?->id_tramite_tipo, 'id_tramite_tipo')],
            'codigo' => $tipo ? [] : ['required', 'string', 'max:30', 'regex:/^[a-z0-9]+$/', Rule::unique('tramite_tipo', 'codigo')],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'idConceptoPago' => [
                Rule::requiredIf($this->activo),
                'nullable',
                Rule::exists('concepto_pago', 'id_concepto_pago')->where(fn ($q) => $q
                    ->where('concepto_pago_estado', 1)
                    ->orWhere('id_concepto_pago', $tipo?->id_concepto_pago ?? 0)),
            ],
            'requisitos' => ['required', 'array', 'min:1'],
            'requisitos.*' => [Rule::exists('tramite_requisito', 'id_tramite_requisito')->where('activo', true)],
            'areas' => ['required', 'array', 'min:1'],
            'areas.*' => [Rule::exists('tramite_area', 'id_tramite_area')->where('evalua', true)->where('activo', true)],
            'activo' => ['boolean'],
        ];
    }

    private function mensajes(): array
    {
        return [
            'codigo.regex' => 'Usa solo letras minúsculas y números, sin espacios ni tildes.',
            'idConceptoPago.required' => 'Para publicarla, elige su concepto de pago.',
            'requisitos.required' => 'Marca al menos un requisito.',
            'areas.required' => 'Marca al menos un área que la evalúe.',
        ];
    }

    private function limpiarFormulario(): void
    {
        $this->reset('idTipo', 'nombre', 'codigo', 'descripcion', 'idConceptoPago', 'requisitos', 'areas', 'activo');
        $this->resetErrorBag();
    }

    /** "Constancia de no adeudo" → "noadeudo"; si ya existe, le agrega un número. */
    private static function codigoDesde(string $nombre): string
    {
        $base = Str::limit(Str::slug(preg_replace('/^constancia\s+(de\s+)?/iu', '', $nombre), ''), 28, '') ?: 'constancia';
        $codigo = $base;

        for ($n = 2; Tipo::query()->where('codigo', $codigo)->exists(); $n++) {
            $codigo = $base.$n;
        }

        return $codigo;
    }

    /** ['a', 'b', 'c'] → "a, b y c" */
    private static function enumerar(array $partes): string
    {
        return collect($partes)->join(', ', ' y ');
    }
}
