{{--
    Firma del responsable (App\Http\Livewire\Tramite\Personal\SubirFirma). A la izquierda la imagen: la zona para
    subirla (con la firma actual, si tiene), o la firma ya preparada con su vista previa y lo que el sistema revisó.
    A la derecha, las recomendaciones; o, con la firma preparada, cómo se verá en el informe y el botón para guardarla.
--}}
@php
    // Garabato ficticio para los ejemplos de "así sí" y "así no": no es la firma de nadie
    $garabato = '<svg viewBox="0 0 600 200" aria-hidden="true" focusable="false"><g fill="none" stroke="#1E2B5C" stroke-linecap="round" stroke-linejoin="round">'
        . '<path stroke-width="5" d="M58 128c10-38 34-74 58-80 20-5 22 22 8 48-15 28-42 52-52 44-9-7 14-36 40-52 30-19 50-12 46 10-4 21-26 38-22 46 5 9 26-22 44-40 16-16 30-15 26 2-4 16-16 30-10 36 7 7 24-16 36-30 10-12 22-14 22-2 0 12-12 24-6 30 8 8 26-18 40-28"/>'
        . '<path stroke-width="4.5" d="M352 112c14-22 34-42 52-44 16-2 14 18 2 32-12 13-28 20-24 26 5 7 30-10 48-24 15-12 30-14 30-2 0 10-14 18-8 24 7 7 30-12 46-26"/>'
        . '<path stroke-width="3.5" d="M70 162c80-14 220-22 330-18 50 2 96 8 128 14"/></g></svg>';
    $consejos = [
        ['image', 'Fondo transparente', 'Guárdala en PNG sin fondo. Si solo la tienes sobre papel blanco, deja activo «Quitar el fondo blanco».'],
        ['camera', 'Buena calidad', 'Mínimo 600 × 200 px; mejor 1200 × 400 px. Escanéala a 300 ppp, o fotografíala con buena luz y sin sombras.'],
        ['pen', 'Trazo nítido', 'Tinta negra o azul oscuro sobre papel blanco liso.'],
        ['crop', 'Solo la firma', 'Recortada al borde y horizontal, sin sello, sin nombre y sin líneas: el informe ya pone el nombre y el cargo.'],
        ['shield', 'Cuídala', 'No uses páginas web para quitarle el fondo: la firma es un dato personal. Aquí se hace sin enviarla a otro sitio.'],
    ];
    $areas = $otras->isNotEmpty() ? $area->nombre.' y '.$otras->join(', ', ' y ') : $area->nombre;
@endphp
<div class="row g-5">
    <div class="col-xl-7">
        <div class="card card-flush h-100 {{ $area->tono() }}">
            <div class="card-header pt-6 align-items-start flex-nowrap gap-4">
                <span class="tramite-simbolo"><x-tramite.icon name="signature" /></span>
                <div class="card-title flex-column align-items-start flex-grow-1 min-w-0 m-0">
                    <h2 class="fw-bold fs-4 text-gray-900 mb-1">Imagen de la firma</h2>
                    <span class="fs-7 tramite-sub fw-semibold">Es opcional: sin firma, los informes se firman a mano</span>
                </div>
            </div>
            <div class="card-body pt-4">
                @if (! $persona)
                    <x-tramite.vacio icono="star">
                        {{ $area->nombre }} aún no tiene responsable. En Personal por área, edita a una persona del área y márcala como responsable.
                    </x-tramite.vacio>
                    <div class="text-center">
                        <a href="{{ route('tramite.personal.areas') }}" class="btn btn-light-primary fw-semibold d-inline-flex align-items-center gap-2">
                            <x-tramite.icon name="arrow-left" />Ir a Personal por área
                        </a>
                    </div>
                @else
                    <div class="d-flex align-items-center gap-3 mb-6">
                        <span class="tramite-avatar" aria-hidden="true">{{ $persona['iniciales'] }}</span>
                        <div class="min-w-0">
                            <div class="fw-bold text-gray-900 fs-5">{{ $persona['nombre'] }}</div>
                            <div class="fs-7 tramite-sub">Responsable de {{ $areas }} · su firma irá en los informes {{ $otras->isNotEmpty() ? 'de esas áreas' : 'del área' }}</div>
                        </div>
                    </div>

                    @if ($vista)
                        <div class="tramite-archivo-firma">
                            <x-tramite.icon name="image" class="fs-2 text-gray-700" />
                            <div class="flex-grow-1 min-w-0">
                                <div class="fw-bold text-gray-900 text-truncate">{{ $datos['nombre'] }}</div>
                                <div class="fs-7 tramite-sub">Preparada: {{ $datos['ancho'] }} × {{ $datos['alto'] }} px · {{ $tamanoLegible }}</div>
                            </div>
                            <x-tramite.boton icono="refresh-cw" color="light" tamano="sm" wire:click="descartar" cargando="Un momento...">Elegir otra imagen</x-tramite.boton>
                        </div>

                        {{-- Cuadros o papel lo cambia Alpine: el bloque es wire:ignore y se vuelve a crear con cada imagen (wire:key) --}}
                        <div class="position-relative mt-6">
                            <div class="tramite-capa-carga" wire:loading.flex wire:target="quitarFondo">
                                <span class="spinner-border text-primary" role="status"><span class="visually-hidden">Preparando la firma</span></span>
                            </div>
                            <div wire:key="vista-{{ $temporal }}" wire:ignore x-data="{ fondo: 'cuadros' }">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                                    <span class="fs-7 fw-bold text-uppercase text-gray-700">Vista previa</span>
                                    <div class="d-flex gap-2" role="group" aria-label="Fondo de la vista previa">
                                        <button type="button" class="btn btn-sm btn-light tramite-fondo" x-bind:class="{ active: fondo === 'cuadros' }"
                                            x-on:click="fondo = 'cuadros'" x-bind:aria-pressed="fondo === 'cuadros' ? 'true' : 'false'">Cuadros</button>
                                        <button type="button" class="btn btn-sm btn-light tramite-fondo" x-bind:class="{ active: fondo === 'papel' }"
                                            x-on:click="fondo = 'papel'" x-bind:aria-pressed="fondo === 'papel' ? 'true' : 'false'">Papel</button>
                                    </div>
                                </div>
                                <div class="tramite-firma-vista" x-bind:class="fondo === 'cuadros' ? 'tramite-cuadros' : 'tramite-papel'">
                                    <img src="{{ $vista }}" alt="Vista previa de la firma de {{ $persona['nombre'] }}, ya preparada">
                                </div>
                                <div class="fs-7 tramite-sub mt-2">Con cuadros se nota si quedó algo del fondo; con papel, se ve como impresa.</div>
                            </div>
                        </div>

                        @if ($datos['fondo'] !== 'transparente')
                            <label class="form-check form-switch form-check-custom form-check-solid align-items-start gap-1 mt-6">
                                <input class="form-check-input mt-1" type="checkbox" wire:model="quitarFondo" wire:loading.attr="disabled" wire:target="quitarFondo">
                                <span class="form-check-label">
                                    <span class="fw-semibold text-gray-900 d-block">Quitar el fondo blanco</span>
                                    <span class="fs-7 tramite-sub">Para firmas escaneadas o fotografiadas sobre papel. Se hace aquí mismo, sin enviarla a otro sitio.</span>
                                </span>
                            </label>
                        @endif

                        <div class="separator my-6"></div>
                        <div class="fs-7 fw-bold text-uppercase text-gray-700 mb-3">El sistema la revisó</div>
                        <ul class="tramite-revision">
                            @foreach ($revision as [$bien, $titulo, $texto])
                                <li>
                                    <span class="tramite-simbolo tramite-simbolo-sm {{ $bien ? 'tono-verde' : 'tono-ambar' }}">
                                        <x-tramite.icon :name="$bien ? 'check-circle' : 'alert-triangle'" />
                                    </span>
                                    <div>
                                        <div class="fw-bold text-gray-900">{{ $titulo }}</div>
                                        <div class="fs-7 tramite-sub">{{ $texto }}</div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        @if ($firma)
                            <div class="fs-7 fw-bold text-uppercase text-gray-700 mb-3">Firma actual</div>
                            <div class="tramite-archivo-firma mb-7">
                                <span class="tramite-firma-mini">
                                    <img src="{{ route('tramite.personal.firma', ['firma' => $firma, 'v' => $firma->updated_at?->timestamp]) }}" alt="Firma actual de {{ $persona['nombre'] }}">
                                </span>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="fw-bold text-gray-900">Cargada el {{ $firma->updated_at?->format('d/m/Y') }}</div>
                                    <div class="fs-7 tramite-sub">
                                        {{ $firma->ancho }} × {{ $firma->alto }} px{{ $firma->cargadoPor ? ' · por '.\App\Http\Livewire\Tramite\Personal\Areas::nombre($firma->cargadoPor) : '' }}
                                    </div>
                                </div>
                                <button type="button" class="btn btn-sm btn-light-danger fw-semibold d-inline-flex align-items-center gap-2"
                                    wire:loading.attr="disabled" wire:target="quitarFirma" x-data="{}"
                                    x-on:click="$confirmar({ titulo: '¿Quitar la firma?', texto: {{ Js::from('Los informes de '.$areas.' se firmarán a mano.') }}, confirmar: 'Sí, quitar', icono: 'warning' }).then(ok => ok && $wire.quitarFirma())">
                                    <x-tramite.icon name="trash" />Quitar firma
                                </button>
                            </div>
                            <div class="fs-7 fw-bold text-uppercase text-gray-700 mb-3">Cambiarla por otra</div>
                        @endif

                        <div x-data="{ arrastrando: false, subiendo: false, progreso: 0 }"
                            x-on:livewire-upload-start="subiendo = true; progreso = 0" x-on:livewire-upload-finish="subiendo = false"
                            x-on:livewire-upload-error="subiendo = false" x-on:livewire-upload-progress="progreso = $event.detail.progress">
                            <label for="firma-archivo" class="tramite-subir-firma mb-0" x-bind:class="{ 'tramite-arrastrando': arrastrando }"
                                x-on:dragover.prevent="arrastrando = true" x-on:dragleave.prevent="arrastrando = false"
                                x-on:drop.prevent="arrastrando = false; if ($event.dataTransfer.files.length) { subiendo = true; progreso = 0; $wire.upload('imagen', $event.dataTransfer.files[0], () => subiendo = false, () => subiendo = false, e => progreso = e.detail.progress) }">
                                <x-tramite.icon name="image-plus" />
                                <span class="fs-5 fw-bold text-gray-900">Arrastra aquí la imagen de la firma</span>
                                <span class="fs-7 tramite-sub mb-2">PNG con fondo transparente (recomendado) o JPG · hasta 2 MB · mínimo 600 × 200 px</span>
                                <span class="btn btn-sm btn-primary fw-semibold d-inline-flex align-items-center gap-2"><x-tramite.icon name="image" />Elegir imagen</span>
                                <input id="firma-archivo" type="file" class="visually-hidden" accept="image/png,image/jpeg" wire:model="imagen">
                            </label>
                            <div class="mt-4" x-show="subiendo" style="display: none">
                                <div class="fs-7 fw-semibold text-gray-800 mb-2">Subiendo la imagen… <span x-text="progreso + ' %'"></span></div>
                                <div class="progress h-6px"><div class="progress-bar bg-primary" role="progressbar" x-bind:style="'width: ' + progreso + '%'"></div></div>
                            </div>
                            <div class="align-items-center gap-3 mt-4 fs-7 fw-semibold text-gray-800" wire:loading.flex wire:target="imagen">
                                <span class="spinner-border spinner-border-sm text-primary" role="status"></span>Preparando la firma: quitando el fondo y recortándola…
                            </div>
                        </div>
                        @error('imagen')
                            <div class="text-danger fs-7 fw-semibold d-flex align-items-start gap-2 mt-4" role="alert">
                                <x-tramite.icon name="info-circle" class="fs-5 mt-1" /><span>{{ $message }}</span>
                            </div>
                        @enderror

                        <label class="form-check form-switch form-check-custom form-check-solid align-items-start gap-1 mt-6">
                            <input class="form-check-input mt-1" type="checkbox" wire:model.defer="quitarFondo">
                            <span class="form-check-label">
                                <span class="fw-semibold text-gray-900 d-block">Quitar el fondo blanco si lo tiene</span>
                                <span class="fs-7 tramite-sub">Para firmas escaneadas o fotografiadas sobre papel. Se hace aquí mismo, sin enviarla a otro sitio.</span>
                            </span>
                        </label>
                    @endif

                    <div class="tramite-nota mt-7">
                        <x-tramite.icon name="lock" />
                        <span>La firma se guarda en privado, sin enlace público. Solo Administración del módulo o el superadministrador de SIEPG pueden
                            cargarla o cambiarla, y se usa solo en los informes del área.</span>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        @if ($vista && $persona)
            <div class="card card-flush h-100 {{ $area->tono() }}">
                <div class="card-header pt-6 align-items-start flex-nowrap gap-4">
                    <span class="tramite-simbolo"><x-tramite.icon name="file-detail" /></span>
                    <div class="card-title flex-column align-items-start flex-grow-1 min-w-0 m-0">
                        <h2 class="fw-bold fs-4 text-gray-900 mb-1">Así se verá en el informe</h2>
                        <span class="fs-7 tramite-sub fw-semibold">El cierre del informe, con la firma</span>
                    </div>
                </div>
                <div class="card-body pt-4">
                    <div class="tramite-recorte" aria-label="Ejemplo del cierre de un informe con la firma">
                        <p>Es todo cuanto informo para su conocimiento y fines que estime pertinentes.</p>
                        <p>Atentamente,</p>
                        <div class="tramite-recorte-firma">
                            <div class="tramite-recorte-imagen"><img src="{{ $vista }}" alt=""></div>
                            <div class="tramite-recorte-linea">{{ $persona['nombre'] }}</div>
                            <div>Responsable de {{ $area->nombre }}</div>
                        </div>
                    </div>
                    <p class="fs-7 tramite-sub mt-4 mb-0">Va sobre su nombre, en los informes que genere el área.{{ $firma ? ' Reemplaza a la firma actual.' : '' }}</p>
                    <div class="d-flex flex-wrap justify-content-end gap-3 mt-6">
                        <x-tramite.boton color="light" wire:click="cancelar" cargando="Saliendo...">Cancelar</x-tramite.boton>
                        <x-tramite.boton icono="check" wire:click="guardar" cargando="Guardando...">Guardar firma</x-tramite.boton>
                    </div>
                </div>
            </div>
        @else
            <div class="card card-flush h-100 tono-verde">
                <div class="card-header pt-6 align-items-start flex-nowrap gap-4">
                    <span class="tramite-simbolo"><x-tramite.icon name="badge-check" /></span>
                    <div class="card-title flex-column align-items-start flex-grow-1 min-w-0 m-0">
                        <h2 class="fw-bold fs-4 text-gray-900 mb-1">Recomendaciones</h2>
                        <span class="fs-7 tramite-sub fw-semibold">Para que se vea bien impresa</span>
                    </div>
                </div>
                <div class="card-body pt-4">
                    <ul class="tramite-recomendaciones">
                        @foreach ($consejos as [$icono, $titulo, $texto])
                            <li>
                                <span class="tramite-simbolo tramite-simbolo-sm tono-gris"><x-tramite.icon :name="$icono" /></span>
                                <div>
                                    <div class="fw-bold text-gray-900">{{ $titulo }}</div>
                                    <div class="fs-7 tramite-sub">{{ $texto }}</div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <div class="row g-4 mt-4">
                        <div class="col-6">
                            <div class="tramite-ejemplo-firma tramite-cuadros">{!! $garabato !!}</div>
                            <div class="mt-2 fs-7 fw-semibold text-gray-800 d-flex align-items-center gap-1">
                                <x-tramite.icon name="check-circle" class="tono-verde tramite-texto" />Así: PNG sin fondo
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="tramite-ejemplo-firma tramite-ejemplo-firma-mal">{!! $garabato !!}</div>
                            <div class="mt-2 fs-7 fw-semibold text-gray-800 d-flex align-items-center gap-1">
                                <x-tramite.icon name="x-circle" class="tono-rojo tramite-texto" />Así no: foto con fondo
                            </div>
                        </div>
                    </div>
                    <div class="fs-8 tramite-sub mt-2">Firma de ejemplo: un garabato ficticio.</div>
                </div>
            </div>
        @endif
    </div>
</div>
