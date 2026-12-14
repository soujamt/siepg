<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Exceptions\Tramite\TramiteException;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Area;
use App\Models\Tramite\Firma;
use App\Services\Tramite\AlmacenDocumentos;
use App\Services\Tramite\FirmaImagen;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Firma del responsable de un área que evalúa, para que sus informes salgan firmados. Es opcional: sin ella, los
 * informes se firman a mano. La cargan Administración del módulo o el superadministrador de SIEPG (que pertenece a
 * Administración por su área de SIEPG): gate tramite.administrar.
 *
 * Al subir la imagen se prepara al instante (FirmaImagen: sin fondo y recortada) y se muestra con una revisión de
 * su calidad y cómo se verá en el informe; recién al guardar reemplaza a la anterior.
 */
class SubirFirma extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    public int $idArea;

    /** @var TemporaryUploadedFile|null */
    public $imagen = null;

    public bool $quitarFondo = true;

    /** Firma ya preparada para verla antes de guardarla: el temporal (FirmaImagen::esTemporal) y sus datos. */
    public ?string $temporal = null;

    /** @var array{nombre?: string, ancho?: int, alto?: int, tamano?: int, fondo?: string} */
    public array $datos = [];

    public function mount(Area $area): void
    {
        $this->authorize('tramite.administrar');
        abort_unless($area->activo && $area->puedeTenerResponsable(), 404);
        $this->idArea = $area->id_tramite_area;
    }

    public function hydrate(): void
    {
        $this->authorize('tramite.administrar');
    }

    public function updatedImagen(): void
    {
        $this->validateOnly('imagen', [
            'imagen' => [
                'required',
                'file',
                'mimes:png,jpg,jpeg',
                'max:'.FirmaImagen::MAXIMO_KB,
                'dimensions:min_width='.FirmaImagen::MINIMO_ANCHO.',min_height='.FirmaImagen::MINIMO_ALTO
                    .',max_width='.FirmaImagen::MAXIMO_LADO.',max_height='.FirmaImagen::MAXIMO_LADO,
            ],
        ], [
            'imagen.required' => 'Elige la imagen de la firma.',
            'imagen.mimes' => 'La imagen debe ser PNG o JPG.',
            'imagen.max' => 'La imagen pesa más de 2 MB. Recórtala a la firma o guárdala más liviana.',
            'imagen.dimensions' => 'La imagen debe medir al menos '.FirmaImagen::MINIMO_ANCHO.' × '.FirmaImagen::MINIMO_ALTO
                .' px (y no más de '.FirmaImagen::MAXIMO_LADO.' px por lado). Escanéala a 300 ppp.',
        ]);

        $this->preparar();
    }

    /** Con otra opción de fondo, se vuelve a preparar la misma imagen. */
    public function updatedQuitarFondo(): void
    {
        if ($this->imagen instanceof TemporaryUploadedFile && $this->temporal) {
            $this->preparar();
        }
    }

    /** Elegir otra imagen: se descarta la preparada. */
    public function descartar(FirmaImagen $firmas): void
    {
        $firmas->descartar($this->temporal);
        $this->reset('imagen', 'temporal', 'datos');
        $this->resetErrorBag();
    }

    /** Volver sin guardar: la imagen preparada se borra. */
    public function cancelar(FirmaImagen $firmas)
    {
        $firmas->descartar($this->temporal);

        return redirect()->route('tramite.personal.areas');
    }

    public function guardar(FirmaImagen $firmas)
    {
        $area = $this->area();

        if (! $area->responsable) {
            $this->dispatchBrowserEvent('toast', ['tipo' => 'warning', 'mensaje' => "{$area->nombre} ya no tiene responsable: elige uno antes de cargar su firma."]);

            return null;
        }

        try {
            $firmas->guardar((string) $this->temporal, $area->responsable, Auth::guard(AccesoPersonal::GUARD)->user());
        } catch (TramiteException $e) {
            $this->reset('imagen', 'temporal', 'datos');
            $this->addError('imagen', $e->getMessage());

            return null;
        }

        $this->reset('imagen', 'temporal', 'datos');
        session()->flash('toast', ['tipo' => 'success', 'mensaje' => 'Se guardó la firma de '.Areas::nombre($area->responsable).'.']);

        return redirect()->route('tramite.personal.areas');
    }

    public function quitarFirma(FirmaImagen $firmas)
    {
        $area = $this->area();
        $firma = $area->responsable ? Firma::query()->where('id_usuario', $area->responsable->id_usuario)->first() : null;

        if (! $firma) {
            $this->dispatchBrowserEvent('toast', ['tipo' => 'info', 'mensaje' => 'No tenía una firma cargada.']);

            return null;
        }

        $firmas->quitar($firma);
        $firmas->descartar($this->temporal);
        session()->flash('toast', [
            'tipo' => 'success',
            'mensaje' => 'Se quitó la firma de '.Areas::nombre($area->responsable).': sus informes se firmarán a mano.',
        ]);

        return redirect()->route('tramite.personal.areas');
    }

    public function render(FirmaImagen $firmas)
    {
        $area = $this->area();
        $responsable = $area->responsable;

        // Si el área se quedó sin responsable mientras se preparaba, la imagen ya no tiene a quién ir
        if ($this->temporal && ! $responsable) {
            $firmas->descartar($this->temporal);
            $this->reset('imagen', 'temporal', 'datos');
        }

        $vista = $this->temporal ? $firmas->vistaPrevia($this->temporal) : null;

        // El temporal se borró (pasó un día): hay que volver a subirla
        if ($this->temporal && ! $vista) {
            $this->reset('imagen', 'temporal', 'datos');
        }

        return view('tramite.livewire.personal.subir-firma', [
            'area' => $area,
            'persona' => $responsable ? Areas::persona($responsable) : null,
            'firma' => $responsable ? Firma::query()->with('cargadoPor.trabajador_tipo_trabajador.trabajador')->where('id_usuario', $responsable->id_usuario)->first() : null,
            // Otras áreas de las que es responsable: la misma firma va en sus informes
            'otras' => $responsable
                ? Area::query()->activas()->where('id_usuario_responsable', $responsable->id_usuario)->whereKeyNot($area->getKey())->pluck('nombre')
                : collect(),
            'vista' => $vista,
            'revision' => $vista ? $this->revision() : [],
            'tamanoLegible' => isset($this->datos['tamano']) ? AlmacenDocumentos::tamanoLegible($this->datos['tamano']) : null,
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function preparar(): void
    {
        $firmas = app(FirmaImagen::class);
        $firmas->descartar($this->temporal);
        $this->reset('temporal', 'datos');

        try {
            $resultado = $firmas->preparar($this->imagen->getRealPath(), $this->quitarFondo);
        } catch (TramiteException $e) {
            $this->addError('imagen', $e->getMessage());

            return;
        }

        $this->temporal = $resultado['archivo'];
        $this->datos = [
            'nombre' => mb_strimwidth($this->imagen->getClientOriginalName(), 0, 80, '…'),
            'ancho' => $resultado['ancho'],
            'alto' => $resultado['alto'],
            'tamano' => $resultado['tamano'],
            'fondo' => $resultado['fondo'],
        ];
    }

    /**
     * Lo que el sistema revisó de la firma preparada: [bien, título, explicación].
     *
     * @return list<array{0: bool, 1: string, 2: string}>
     */
    private function revision(): array
    {
        ['ancho' => $ancho, 'alto' => $alto, 'fondo' => $fondo] = $this->datos;

        return [
            match ($fondo) {
                'transparente' => [true, 'PNG con fondo transparente', 'No hizo falta quitar el fondo.'],
                'quitado' => [true, 'Se quitó el fondo', 'Revisa en la vista previa con cuadros que no queden manchas. Si quedan, prueba con una imagen con más luz.'],
                default => [false, 'Tiene fondo', 'En el informe se verá como un recuadro sobre el papel. Activa «Quitar el fondo blanco».'],
            },
            $ancho >= FirmaImagen::BUEN_ANCHO
                ? [true, "Buena calidad: {$ancho} × {$alto} px", 'Se verá nítida al imprimir.']
                : [false, "Calidad baja: {$ancho} × {$alto} px", 'Puede verse borrosa al imprimir. Escanéala a 300 ppp, o recórtala más cerca de la firma.'],
            $ancho >= $alto * FirmaImagen::BUENA_PROPORCION
                ? [true, 'Horizontal y recortada al borde', 'Se ajusta sola al espacio de la firma.']
                : [false, 'Casi tan alta como ancha', 'Se verá pequeña en el informe. Recórtala sin el nombre, el sello ni líneas.'],
        ];
    }

    private function area(): Area
    {
        return Area::query()->activas()
            ->with('responsable.trabajador_tipo_trabajador.trabajador.administrativo.area_administrativo')
            ->findOrFail($this->idArea);
    }
}
