<?php

namespace App\Http\Livewire\Tramite\Personal;

use App\Exceptions\Tramite\TramiteException;
use App\Http\Middleware\Tramite\AccesoPersonal;
use App\Models\Tramite\Area;
use App\Models\Tramite\Firma;
use App\Models\Usuario;
use App\Services\Tramite\AlmacenDocumentos;
use App\Services\Tramite\Equipo;
use App\Services\Tramite\FirmaImagen;
use App\Services\Tramite\Informes;
use App\Services\Tramite\ProblemaDeArchivo;
use App\Services\Tramite\Texto;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Firma del responsable de un área que evalúa, para que sus informes salgan firmados. Es opcional: sin ella, los informes se firman a
 * mano. La cargan Administración del módulo o el superadministrador de SIEPG (que pertenece a Administración por su área de SIEPG): gate
 * tramite.administrar.
 *
 * Al subir la imagen se prepara al instante (FirmaImagen: sin fondo y recortada) y se muestra con lo que el sistema revisó y cómo saldrá
 * en el informe; recién al guardar reemplaza a la anterior. Si no sirve, se dice en su misma fila, con la forma de arreglarla.
 */
class SubirFirma extends Component
{
    use AuthorizesRequests;
    use WithFileUploads {
        startUpload as private pedirLaSubida;
    }

    public int $idArea;

    /** @var TemporaryUploadedFile|null */
    public $imagen = null;

    public bool $quitarFondo = true;

    /** Firma ya preparada para verla antes de guardarla: el temporal (FirmaImagen::esTemporal) y sus datos. */
    public ?string $temporal = null;

    /** @var array{nombre?: string, original?: string, ancho?: int, alto?: int, fondo?: string} */
    public array $datos = [];

    /** @var array{archivo?: string, medidas?: string, problema?: string, arreglo?: string} por qué no sirvió la última que eligió */
    public array $problema = [];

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

    /* ------------------------------------------------------------------ La imagen */

    /** Livewire lo llama antes de subirla, con su nombre y su peso. Si no sirve, no se sube. */
    public function startUpload($nombre, $archivo, $varios): void
    {
        $elegida = (string) ($archivo[0]['name'] ?? '');

        if ($nombre === 'imagen' && $porque = $this->porSuNombreYPeso($elegida, (int) ($archivo[0]['size'] ?? 0))) {
            $this->emit('upload:errored', $nombre)->self();
            $this->noSirve($elegida, '', ...$porque);

            return;
        }

        $this->pedirLaSubida($nombre, $archivo, $varios);
    }

    /** Livewire lo llama si el servidor no aceptó el archivo o la subida se cortó. */
    public function uploadErrored($nombre, $errores, $varios): void
    {
        $this->emit('upload:errored', $nombre)->self();
        $this->noSirve('', '', 'No se terminó de subir.', 'Revisa tu conexión y elígela de nuevo.');
    }

    public function updatedImagen(): void
    {
        $this->problema = [];
        $this->preparar();
    }

    /** Con otra opción de fondo, se vuelve a preparar la misma imagen. */
    public function updatedQuitarFondo(): void
    {
        if ($this->imagen instanceof TemporaryUploadedFile && $this->temporal) {
            $this->preparar();
        }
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
        $responsable = $this->responsable($area);

        if (! $responsable) {
            $this->avisar('warning', "{$area->nombre} ya no tiene responsable: elige uno antes de cargar su firma.");

            return null;
        }

        try {
            $firmas->guardar((string) $this->temporal, $responsable, Auth::guard(AccesoPersonal::GUARD)->user());
        } catch (TramiteException $e) {
            $this->noSirve('', '', ...$this->enDos($e->getMessage()));

            return null;
        }

        $this->reset('imagen', 'temporal', 'datos');
        // Personal por área lo dice en su alerta
        session()->flash('tramite-areas', [
            'titulo' => 'Se guardó la firma de '.Equipo::nombre($responsable),
            'texto' => 'Desde ahora, los informes de '.$this->areasDe($responsable).' salen firmados.',
        ]);

        return redirect()->route('tramite.personal.areas');
    }

    public function quitarFirma(FirmaImagen $firmas): void
    {
        $responsable = $this->responsable($this->area());
        $firma = $responsable ? Firma::query()->where('id_usuario', $responsable->id_usuario)->first() : null;

        if (! $firma) {
            $this->avisar('info', 'No tenía una firma cargada.');

            return;
        }

        $firmas->quitar($firma);
        $this->avisar('success', 'Se quitó la firma de '.Equipo::nombre($responsable).'. Sus informes se firmarán a mano.');
        $this->dispatchBrowserEvent('tramite-enfocar', ['id' => 'elegir-firma']);
    }

    /* ------------------------------------------------------------------ La pantalla */

    public function render(FirmaImagen $firmas, Informes $informes)
    {
        $area = $this->area();
        $responsable = $this->responsable($area);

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
            'persona' => $responsable ? Equipo::persona($responsable) : null,
            'inactivo' => $responsable && (int) $responsable->usuario_estado === 0,
            'firma' => $responsable ? Firma::query()->with('cargadoPor.trabajador_tipo_trabajador.trabajador')->where('id_usuario', $responsable->id_usuario)->first() : null,
            'areas' => $responsable ? $this->areasDe($responsable) : '',
            'vista' => $vista,
            'revision' => $vista ? $this->revision() : [],
            'pie' => $responsable ? $informes->alPie($area, $responsable) : [],
        ]);
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function preparar(): void
    {
        $firmas = app(FirmaImagen::class);
        $firmas->descartar($this->temporal);
        $this->reset('temporal', 'datos');

        if (! $this->imagen instanceof TemporaryUploadedFile) {
            $this->reset('imagen');

            return;
        }

        $nombre = mb_strimwidth($this->imagen->getClientOriginalName(), 0, 80, '…');
        $bytes = (int) $this->imagen->getSize();
        [$ancho, $alto] = @getimagesize($this->imagen->getRealPath()) ?: [0, 0];
        $medidas = $ancho > 0 ? "{$ancho} × {$alto} px" : '';
        $rechazada = $medidas.(self::esUnaPagina($ancho, $alto) ? ' · la página entera' : '');

        if ($porque = $this->porSuNombreYPeso($nombre, $bytes) ?? $this->porDentro($ancho, $alto)) {
            $this->noSirve($nombre, $rechazada, ...$porque);

            return;
        }

        try {
            $resultado = $firmas->preparar($this->imagen->getRealPath(), $this->quitarFondo);
        } catch (TramiteException $e) {
            $this->noSirve($nombre, $rechazada, ...$this->enDos($e->getMessage()));

            return;
        }

        $this->temporal = $resultado['archivo'];
        $this->datos = [
            'nombre' => $nombre,
            'original' => $medidas.' · '.AlmacenDocumentos::tamanoLegible($bytes),
            'ancho' => $resultado['ancho'],
            'alto' => $resultado['alto'],
            'fondo' => $resultado['fondo'],
        ];
    }

    /** @return array{0: string, 1: string}|null por qué no sirve y cómo se arregla */
    private function porSuNombreYPeso(string $nombre, int $bytes): ?array
    {
        $maximo = FirmaImagen::MAXIMO_KB * 1024;

        return match (true) {
            ! in_array(strtolower(pathinfo($nombre, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'], true) => ['No es PNG ni JPG.', 'Guárdala en uno de esos formatos y elígela de nuevo.'],
            $bytes <= 0 => ['Está vacía.', 'Ábrela para comprobarla y elige otra.'],
            $bytes > $maximo => [ProblemaDeArchivo::pesa($bytes, $maximo), 'Recórtala a la firma o guárdala más liviana.'],
            default => null,
        };
    }

    /** Escaneó la hoja completa en lugar de recortar la firma: tiene las proporciones de una A4 o una carta. */
    private static function esUnaPagina(int $ancho, int $alto): bool
    {
        return $ancho >= 1000 && $alto > $ancho * 1.25 && $alto < $ancho * 1.45;
    }

    /** @return array{0: string, 1: string}|null */
    private function porDentro(int $ancho, int $alto): ?array
    {
        $esImagen = in_array($this->imagen->getMimeType(), ['image/png', 'image/jpeg'], true) && $ancho > 0;

        return match (true) {
            ! $esImagen => ['No se pudo leer.', 'Guárdala de nuevo como PNG o JPG y elígela otra vez.'],
            $ancho < FirmaImagen::MINIMO_ANCHO || $alto < FirmaImagen::MINIMO_ALTO => [
                'Es muy pequeña: el mínimo es '.FirmaImagen::MINIMO_ANCHO.' × '.FirmaImagen::MINIMO_ALTO.' px.', 'Escanéala a 300 ppp o usa una foto más grande.',
            ],
            max($ancho, $alto) > FirmaImagen::MAXIMO_LADO => ['Es muy grande: el máximo es '.FirmaImagen::MAXIMO_LADO.' px por lado.', 'Recórtala a la firma.'],
            default => null,
        };
    }

    /** La que hubiera preparada se queda fuera: la iba a reemplazar. */
    private function noSirve(string $archivo, string $medidas, string $problema, string $arreglo): void
    {
        app(FirmaImagen::class)->descartar($this->temporal);
        $this->reset('imagen', 'temporal', 'datos');
        $this->problema = ['archivo' => mb_strimwidth($archivo, 0, 80, '…'), 'medidas' => $medidas, 'problema' => $problema, 'arreglo' => $arreglo];
    }

    /** Un mensaje de FirmaImagen: la primera oración dice qué pasa y lo demás, cómo se arregla. */
    private function enDos(string $mensaje): array
    {
        return array_pad(preg_split('/(?<=\.)\s+/u', $mensaje, 2), 2, '');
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
                'transparente' => [true, 'Fondo transparente', 'Ya venía así: no hizo falta quitarlo.'],
                'quitado' => [true, 'Se quitó el fondo', 'Mira la vista con cuadros: no deben quedar manchas.'],
                default => [false, 'Tiene fondo', 'En el informe se vería como un recuadro sobre el papel. Marca «Quitar el fondo blanco».'],
            },
            $ancho >= FirmaImagen::BUEN_ANCHO
                ? [true, "Buena calidad: {$ancho} × {$alto} px", 'Se verá nítida al imprimir.']
                : [false, "Calidad baja: {$ancho} × {$alto} px", 'Es lo que mide ya recortada. Puede verse borrosa al imprimir: escanéala a 300 ppp.'],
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

    /** El responsable, mientras siga en el área. Con su usuario inactivo no firma (Area::quienFirma), pero su firma se puede cambiar o quitar. */
    private function responsable(Area $area): ?Usuario
    {
        return $area->responsable && $area->tieneUsuario($area->responsable) ? $area->responsable : null;
    }

    /** Las áreas cuyos informes firma: si es responsable de dos, la misma firma va en los de las dos. */
    private function areasDe(Usuario $responsable): string
    {
        return Texto::enumerar(Area::query()->activas()->evaluadoras()->where('id_usuario_responsable', $responsable->id_usuario)
            ->orderBy('id_tramite_area')->get()->filter(fn (Area $area) => $area->tieneUsuario($responsable))->pluck('nombre'));
    }

    private function avisar(string $tipo, string $mensaje): void
    {
        $this->dispatchBrowserEvent('toast', ['tipo' => $tipo, 'mensaje' => $mensaje]);
    }
}
