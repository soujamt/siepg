<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Models\ConceptoPago;
use App\Models\Tramite\Requisito;
use App\Models\Tramite\Tipo;
use App\Services\Tramite\ConstanciaPdf;
use App\Services\Tramite\PlantillaConstancia;
use App\Services\Tramite\Texto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Crear o editar un tipo de constancia, solo Administración (TipoPolicy). A la izquierda los datos (lo que ve el
 * estudiante, la sigla de su número, el costo, los requisitos en el orden en que se piden, el texto de la constancia
 * y si está publicada); a la derecha, cómo la ve el estudiante y cómo sale la constancia, con datos de ejemplo.
 *
 * El color no se elige: a un tipo nuevo le toca el primero libre (Tipo::colorLibre) y es el de los reportes. Su código
 * tampoco: sale del nombre al crearlo y después no cambia. El texto de la constancia lleva los datos entre corchetes
 * (PlantillaConstancia); si queda igual al predeterminado no se guarda, así sigue al predeterminado.
 * Los cambios valen para las solicitudes nuevas: las que ya están en trámite conservan sus documentos
 * (Expediente::requisitosPedidos); la constancia sí sale con el texto vigente al imprimirla.
 */
class EditarTipo extends Component
{
    use AuthorizesRequests;

    /** Palabras que no dan letra a la sigla. */
    private const SIN_SIGLA = ['DE', 'DEL', 'LA', 'LAS', 'EL', 'LOS', 'Y', 'E', 'EN', 'A', 'AL', 'POR', 'PARA', 'CON'];

    /** Requisitos con los que empieza un tipo nuevo: los que piden todas las constancias. */
    private const REQUISITOS_COMUNES = ['solicitud', 'record'];

    public ?int $idTipo = null;

    public string $nombre = '';

    /** Va antes del número de la constancia: CNA816. Si se deja vacía, se toma del nombre. */
    public string $sigla = '';

    public string $descripcion = '';

    public string $icono = '';

    /** id_concepto_pago, o null. Sin tipo de dato: llega como texto desde select2. */
    public $idConceptoPago = null;

    /** @var list<int> ids de tramite_requisito, en el orden en que los adjunta el estudiante */
    public array $requisitos = [];

    public bool $activo = false;

    /** Texto de la constancia, con los datos entre corchetes. */
    public string $plantilla = '';

    public function mount(?Tipo $tipo = null): void
    {
        if ($tipo?->exists) {
            $this->authorize('update', $tipo);
            $tipo->load('requisitos');
            $this->idTipo = $tipo->id_tramite_tipo;
            $this->nombre = $tipo->nombre;
            $this->sigla = (string) $tipo->sigla;
            $this->descripcion = (string) $tipo->descripcion;
            $this->icono = $tipo->simbolo;
            $this->idConceptoPago = $tipo->id_concepto_pago !== null ? (string) $tipo->id_concepto_pago : null;
            $this->requisitos = $tipo->requisitos->pluck('id_tramite_requisito')->map(fn ($id) => (int) $id)->all();
            $this->activo = $tipo->activo;
            $this->plantilla = $tipo->textoConstancia();

            return;
        }

        $this->authorize('create', Tipo::class);
        $this->icono = array_key_first(Tipo::ICONOS);
        $this->plantilla = PlantillaConstancia::GENERAL;
        $this->requisitos = Requisito::query()->activos()->whereIn('codigo', self::REQUISITOS_COMUNES)
            ->orderBy('id_tramite_requisito')->pluck('id_tramite_requisito')->map(fn ($id) => (int) $id)->all();
    }

    public function hydrate(): void
    {
        $this->authorize('viewAny', Tipo::class);
    }

    /** Al corregir un campo se quita su error; sin publicarla, el concepto de pago deja de ser obligatorio. */
    public function updated(string $propiedad): void
    {
        $this->resetErrorBag($propiedad === 'activo' ? 'idConceptoPago' : $propiedad);
    }

    /** Avisa al escribir si hay un dato entre corchetes que no existe. */
    public function updatedPlantilla(): void
    {
        $desconocidos = PlantillaConstancia::desconocidos($this->plantilla);

        if ($desconocidos !== []) {
            $this->addError('plantilla', $this->mensajeDesconocidos($desconocidos));
        }
    }

    /** Vuelve al texto predeterminado del tipo. */
    public function textoPredeterminado(): void
    {
        $codigo = $this->idTipo !== null ? Tipo::query()->whereKey($this->idTipo)->value('codigo') : null;
        $this->plantilla = PlantillaConstancia::predeterminada($codigo);
        $this->resetErrorBag('plantilla');
    }

    public function agregarRequisito(int $id): void
    {
        if (! in_array($id, $this->requisitos, true) && Requisito::query()->activos()->whereKey($id)->exists()) {
            $this->requisitos[] = $id;
            $this->resetErrorBag('requisitos');
            $this->enfocar('subir', $id);
        }
    }

    /** Siempre queda al menos uno: sin él no se puede publicar. */
    public function quitarRequisito(int $id): void
    {
        $quedan = array_values(array_filter(array_map('intval', $this->requisitos), fn (int $actual) => $actual !== $id));

        if ($quedan === []) {
            $this->dispatchBrowserEvent('toast', ['tipo' => 'warning', 'mensaje' => 'Tiene que pedir al menos un documento.']);

            return;
        }

        $this->requisitos = $quedan;
        $this->enfocar('quitar', $quedan[0]);
    }

    /** Sube (-1) o baja (+1) un requisito en el orden en que lo adjunta el estudiante. */
    public function moverRequisito(int $id, int $paso): void
    {
        $lista = array_map('intval', $this->requisitos);
        $posicion = array_search($id, $lista, true);
        $destino = $posicion === false ? null : $posicion + ($paso < 0 ? -1 : 1);

        if ($destino !== null && isset($lista[$destino])) {
            [$lista[$posicion], $lista[$destino]] = [$lista[$destino], $lista[$posicion]];
            $this->requisitos = $lista;
            // El foco sigue en la misma fila; si llegó al tope, pasa a la otra flecha
            $sube = $paso < 0 ? $destino > 0 : $destino === count($lista) - 1;
            $this->enfocar($sube ? 'subir' : 'bajar', $id);
        }
    }

    public function guardar()
    {
        $tipo = $this->idTipo !== null ? Tipo::query()->findOrFail($this->idTipo) : null;
        $tipo ? $this->authorize('update', $tipo) : $this->authorize('create', Tipo::class);

        $this->nombre = trim($this->nombre);
        $this->descripcion = trim($this->descripcion);
        $this->plantilla = trim(preg_replace('/[ \t]*\R[ \t]*/u', ' ', $this->plantilla));
        $this->sigla = mb_strtoupper(trim($this->sigla));
        $this->requisitos = array_values(array_unique(array_map('intval', $this->requisitos)));

        if ($deducida = $this->sigla === '') {
            $this->sigla = self::siglaDesde($this->nombre, $tipo?->id_tramite_tipo);
        }

        try {
            $this->validate($this->reglas($tipo), $this->mensajes(), [
                'nombre' => 'nombre',
                'sigla' => 'sigla',
                'descripcion' => 'descripción',
                'icono' => 'ícono',
                'idConceptoPago' => 'concepto de pago',
                'requisitos' => 'requisitos',
                'plantilla' => 'texto de la constancia',
            ]);
        } catch (ValidationException $e) {
            // La que se tomó del nombre no se queda escrita: si se cambia el nombre, cambia con él
            $this->sigla = $deducida ? '' : $this->sigla;

            throw $e;
        }

        if (($desconocidos = PlantillaConstancia::desconocidos($this->plantilla)) !== []) {
            $this->addError('plantilla', $this->mensajeDesconocidos($desconocidos));

            return null;
        }

        $nuevo = $tipo === null;
        $tipo = DB::transaction(function () use ($tipo) {
            $tipo ??= new Tipo([
                'codigo' => self::codigoDesde($this->nombre),
                'orden' => (int) Tipo::query()->max('orden') + 1,
                'color' => Tipo::colorLibre(),
            ]);
            $tipo->fill([
                'nombre' => $this->nombre,
                'sigla' => $this->sigla,
                'descripcion' => $this->descripcion !== '' ? $this->descripcion : null,
                'icono' => $this->icono,
                'id_concepto_pago' => filled($this->idConceptoPago) ? (int) $this->idConceptoPago : null,
                'activo' => $this->activo,
                // Igual al predeterminado no se guarda: así sigue al predeterminado si cambia
                'plantilla' => $this->plantilla !== PlantillaConstancia::predeterminada($tipo->codigo) ? $this->plantilla : null,
            ]);
            $tipo->color ??= Tipo::colorLibre($tipo->id_tramite_tipo);
            $tipo->save();

            // Se piden en el orden de la lista
            $tipo->requisitos()->sync(collect($this->requisitos)->values()
                ->mapWithKeys(fn (int $id, int $i) => [$id => ['orden' => $i + 1]])->all());

            return $tipo;
        });

        session()->flash('toast', [
            'tipo' => 'success',
            'mensaje' => 'Se guardó la '.Texto::minuscula($tipo->nombre).'.'.($tipo->activo ? '' : ' Queda sin publicar: los estudiantes aún no pueden pedirla.'),
        ]);

        // Una nueva va al final de la lista: la página se abre en ella
        return redirect()->to(route('tramite.personal.tipos').($nuevo ? "#tipo-{$tipo->id_tramite_tipo}" : ''));
    }

    public function render(ConstanciaPdf $pdf)
    {
        $tipo = $this->idTipo !== null ? Tipo::query()->find($this->idTipo) : null;
        $catalogo = Requisito::query()->activos()->orderBy('id_tramite_requisito')->get()->keyBy('id_tramite_requisito');
        // Los activos, más los que ya usa algún tipo aunque los hayan desactivado en SIEPG
        $conceptos = ConceptoPago::query()
            ->where('concepto_pago_estado', 1)
            ->orWhereIn('id_concepto_pago', Tipo::query()->whereNotNull('id_concepto_pago')->select('id_concepto_pago'))
            ->orderBy('concepto_pago')
            ->get();
        $concepto = filled($this->idConceptoPago) ? $conceptos->firstWhere('id_concepto_pago', (int) $this->idConceptoPago) : null;
        $nombre = trim($this->nombre);

        return view('tramite.livewire.personal.editar-tipo', [
            'tipo' => $tipo,
            'codigo' => $tipo ? $tipo->codigo : ($nombre !== '' ? self::codigoDesde($nombre) : null),
            'color' => $tipo?->color ?: Tipo::colorLibre($this->idTipo),
            'conceptos' => $conceptos,
            'concepto' => $concepto,
            'elegidos' => collect($this->requisitos)->map(fn ($id) => $catalogo->get((int) $id))->filter()->values(),
            'disponibles' => $catalogo->except(array_map('intval', $this->requisitos))->values(),
            'compartenConcepto' => filled($this->idConceptoPago)
                ? Tipo::query()->where('id_concepto_pago', (int) $this->idConceptoPago)
                    ->when($this->idTipo, fn (Builder $q, int $id) => $q->whereKeyNot($id))
                    ->pluck('nombre')->all()
                : [],
            'hoja' => $pdf->ejemplo($nombre !== '' ? $nombre : 'Constancia', $this->plantilla, $this->siglaDeLaVista()),
            'datosPlantilla' => PlantillaConstancia::DATOS,
            'esPredeterminado' => trim($this->plantilla) === PlantillaConstancia::predeterminada($tipo?->codigo),
            // El texto de las cuatro de la Oficina de Posgrado; las demás empiezan con uno general
            'esDeLaOficina' => isset(PlantillaConstancia::PREDETERMINADAS[$tipo?->codigo]),
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function reglas(?Tipo $tipo): array
    {
        return [
            'nombre' => ['required', 'string', 'max:150', Rule::unique('tramite_tipo', 'nombre')->ignore($tipo?->id_tramite_tipo, 'id_tramite_tipo')],
            // Sin nombre no hay de dónde tomarla: basta con pedir el nombre
            'sigla' => [Rule::requiredIf($this->nombre !== ''), 'nullable', 'string', 'regex:/^[A-Z]{1,6}$/', Rule::unique('tramite_tipo', 'sigla')->ignore($tipo?->id_tramite_tipo, 'id_tramite_tipo')],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'icono' => ['required', Rule::in(array_keys(Tipo::ICONOS))],
            'idConceptoPago' => [
                Rule::requiredIf($this->activo),
                'nullable',
                Rule::exists('concepto_pago', 'id_concepto_pago')->where(fn ($q) => $q
                    ->where('concepto_pago_estado', 1)
                    ->orWhere('id_concepto_pago', $tipo?->id_concepto_pago ?? 0)),
            ],
            'requisitos' => ['required', 'array', 'min:1'],
            'requisitos.*' => [Rule::exists('tramite_requisito', 'id_tramite_requisito')->where('activo', true)],
            'activo' => ['boolean'],
            'plantilla' => ['required', 'string', 'max:1500', 'regex:/\[ESTUDIANTE\]/u'],
        ];
    }

    private function mensajes(): array
    {
        return [
            'nombre.required' => 'Escribe el nombre de la constancia.',
            'nombre.unique' => 'Ya hay una constancia con ese nombre.',
            'sigla.required' => 'Escribe la sigla que va antes del número, por ejemplo CNA.',
            'sigla.regex' => 'Usa de una a seis letras, sin números, espacios ni tildes: CNA.',
            'sigla.unique' => 'Otra constancia ya usa esa sigla: sus números no se distinguirían.',
            'idConceptoPago.required' => 'Para publicarla, elige su concepto de pago.',
            'requisitos.required' => 'Agrega al menos un requisito.',
            'plantilla.required' => 'Escribe el texto de la constancia.',
            'plantilla.regex' => 'El texto debe llevar [ESTUDIANTE], para que salga el nombre de quien la pide.',
        ];
    }

    /** El foco va al botón de ese requisito, después de cambiar la lista (tramite-expediente.js). */
    private function enfocar(string $boton, int $idRequisito): void
    {
        $this->dispatchBrowserEvent('tramite-enfocar', ['id' => "{$boton}-requisito-{$idRequisito}"]);
    }

    private function mensajeDesconocidos(array $desconocidos): string
    {
        return (count($desconocidos) === 1 ? 'Este dato no existe: ' : 'Estos datos no existen: ').implode(', ', $desconocidos)
            .'. Usa los de «Insertar un dato».';
    }

    /** La sigla escrita o, si está vacía, la que se tomaría del nombre; si no es válida, ninguna (sale una C). */
    private function siglaDeLaVista(): string
    {
        $sigla = trim($this->sigla) !== '' ? mb_strtoupper(trim($this->sigla)) : self::siglaDesde($this->nombre, $this->idTipo);

        return preg_match('/^[A-Z]{1,6}$/', $sigla) ? $sigla : '';
    }

    /**
     * Las iniciales del nombre, como las de la Oficina: "Constancia de no adeudo" → "CNA". Si otra constancia ya la
     * tiene, sigue con las letras de la última palabra: "Constancia de estudios" → "CES", porque "CE" es la de egresado.
     */
    public static function siglaDesde(string $nombre, ?int $idTipo = null): string
    {
        $palabras = array_values(array_filter(preg_split('/[^A-Z]+/', mb_strtoupper(Str::ascii($nombre))),
            fn (string $palabra) => $palabra !== '' && ! in_array($palabra, self::SIN_SIGLA, true)));

        if ($palabras === []) {
            return '';
        }

        $sigla = substr(implode('', array_map(fn (string $palabra) => $palabra[0], $palabras)), 0, 6);
        $ultima = end($palabras);
        $usada = fn (string $sigla) => Tipo::query()->where('sigla', $sigla)
            ->when($idTipo, fn (Builder $q, int $id) => $q->whereKeyNot($id))->exists();

        for ($letra = 1; $usada($sigla) && $letra < strlen($ultima) && strlen($sigla) < 6; $letra++) {
            $sigla .= $ultima[$letra];
        }

        return $sigla;
    }

    /** "Constancia de no adeudo" → "noadeudo"; si ya existe, le agrega un número. */
    public static function codigoDesde(string $nombre): string
    {
        $base = Str::limit(Str::slug(preg_replace('/^constancia\s+(de\s+)?/iu', '', $nombre), ''), 28, '') ?: 'constancia';
        $codigo = $base;

        for ($n = 2; Tipo::query()->where('codigo', $codigo)->exists(); $n++) {
            $codigo = $base.$n;
        }

        return $codigo;
    }
}
