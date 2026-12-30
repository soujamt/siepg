{{--
    Firma del responsable (App\Http\Livewire\Tramite\Personal\SubirFirma). A un lado la imagen: dónde ponerla y cómo debe ser; la firma
    actual, si tiene; o la que se acaba de preparar, con lo que revisó el sistema. Al otro, cómo sale en el informe.

    El archivo se elige y sube como los del estudiante (tramite-archivo.js): lo que dibuja el servidor cambia con cada respuesta y
    «Subiendo» lo dibuja Alpine. El papel del informe y el fondo de la firma son blancos también en el modo oscuro.
--}}
@php
    $sirve = $vista && collect($revision)->every(fn (array $punto) => $punto[0]);
    $verFirma = $firma ? route('tramite.personal.firma', ['firma' => $firma, 'v' => $firma->updated_at?->timestamp]) : null;
    $enPapel = $vista ?? ($problema === [] ? $verFirma : null);
    $como = [
        ['photo', 'Fondo transparente', 'Guárdala en PNG sin fondo. Si está sobre papel blanco, deja marcado «Quitar el fondo blanco».'],
        ['camera', 'Buena calidad', 'Mínimo 600 × 200 px. Escanéala a 300 ppp o fotografíala con buena luz y sin sombras.'],
        ['writing-sign', 'Trazo nítido', 'Tinta negra o azul oscuro sobre papel blanco liso.'],
        ['crop', 'Solo la firma', 'Sin sello, sin nombre y sin líneas: el informe ya pone el nombre y el cargo.'],
        ['lock', 'Cuídala', 'No uses páginas web para quitarle el fondo. Aquí se hace sin enviarla a otro sitio.'],
    ];
    // Un garabato para los dos ejemplos: no es la firma de nadie
    $garabato = '<svg class="tramite-garabato" viewBox="40 24 510 158" aria-hidden="true" focusable="false"><g fill="none" stroke-linecap="round" stroke-linejoin="round">'
        . '<path stroke-width="5" d="M58 128c10-38 34-74 58-80 20-5 22 22 8 48-15 28-42 52-52 44-9-7 14-36 40-52 30-19 50-12 46 10-4 21-26 38-22 46 5 9 26-22 44-40 16-16 30-15 26 2-4 16-16 30-10 36 7 7 24-16 36-30 10-12 22-14 22-2 0 12-12 24-6 30 8 8 26-18 40-28"/>'
        . '<path stroke-width="4.5" d="M352 112c14-22 34-42 52-44 16-2 14 18 2 32-12 13-28 20-24 26 5 7 30-10 48-24 15-12 30-14 30-2 0 10-14 18-8 24 7 7 30-12 46-26"/>'
        . '<path stroke-width="3.5" d="M70 162c80-14 220-22 330-18 50 2 96 8 128 14"/></g></svg>';
@endphp
<div>
    @if (! $persona)
        <x-tramite.mensaje icono="user-question" :titulo="$area->nombre . ' aún no tiene responsable'"
            texto="La firma es de quien responde por los informes del área. En Personal por área, edita a una persona y márcala como responsable; después cargas su firma.">
            <x-tramite.enlace :href="route('tramite.personal.areas')" color="primary" icono="users-group">Ir a Personal por área</x-tramite.enlace>
        </x-tramite.mensaje>
    @else
        <div class="tramite-editor">
            <x-tramite.tarjeta titulo="Imagen de la firma" cuerpo="pt-4"
                :sub="'De ' . $persona['nombre'] . ', responsable ' . ($areas === $area->nombre ? 'del área' : 'de ' . $areas) . '.' . ($vista && $firma ? ' Reemplaza a la que tiene ahora.' : '')">
                @if ($inactivo)
                    <p class="tramite-ojo mb-5" wire:key="inactivo"><x-tramite.icon name="user-off" /><span>Su usuario está inactivo en SIEPG: mientras siga así, los informes salen a nombre de quien los genera.</span></p>
                @endif

                @if ($firma && ! $vista)
                    <div wire:key="actual">
                        <div class="tramite-muestra" data-fondo="cuadros" wire:ignore.self>
                            <div class="arriba"><h3 class="tramite-subtitulo-seccion m-0">Firma actual</h3>
                                @include('tramite.livewire.personal.subir-firma-fondo')</div>
                            <div class="lienzo"><img src="{{ $verFirma }}" alt="La firma de {{ $persona['nombre'] }}"></div>
                        </div>
                        <div class="tramite-firma-de"><span class="cifra">Cargada el <time datetime="{{ $firma->updated_at?->toDateString() }}">{{ $firma->updated_at?->format('d/m/Y') }}</time>{{ $firma->cargadoPor ? ' por ' . \App\Services\Tramite\Equipo::nombre($firma->cargadoPor) : '' }} · {{ $firma->ancho }} × {{ $firma->alto }} px</span>
                            <x-tramite.boton-pregunta accion="quitarFirma" color="light-danger" tamano="sm" icono="trash" peligro pregunta="¿Quitar la firma?" :texto="'Los informes de ' . $areas . ' se firmarán a mano.'" si="Sí, quitar" cargando="Quitando…">Quitar firma</x-tramite.boton-pregunta></div>
                        <h3 class="tramite-subtitulo-seccion mt-6">Cambiarla por otra</h3>
                    </div>
                @endif

                <div data-adjunto wire:key="adjunto" x-data="tramiteArchivo('imagen', { el: 'la firma', tu: 'la firma' })" x-on:click="elegir($event)"
                    x-on:livewire-upload-start="empieza()" x-on:livewire-upload-progress="avanza($event.detail.progress)"
                    x-on:livewire-upload-finish="termina()" x-on:livewire-upload-error="termina(true)"
                    x-on:dragover.prevent="arrastra(true)" x-on:dragleave="arrastra(false)" x-on:drop.prevent="suelta($event)">
                    <div x-show="! subiendo">
                        @if ($problema)
                            <div class="tramite-doc falta error" data-elegir wire:key="problema-{{ md5(implode($problema)) }}">
                                <span class="tramite-doc-icono" aria-hidden="true"><x-tramite.icon name="photo-x" /></span>
                                <div class="tramite-doc-cuerpo">
                                    <div class="tramite-doc-titulo text-break">{{ $problema['archivo'] !== '' ? $problema['archivo'] : 'La imagen de la firma' }}</div>
                                    @if ($problema['medidas'] !== '')
                                        <div class="tramite-doc-texto">{{ $problema['medidas'] }}</div>
                                    @endif
                                    <p class="tramite-doc-error" role="alert"><x-tramite.icon name="alert-circle" /><span><b>{{ $problema['problema'] }}</b> {{ $problema['arreglo'] }}</span></p>
                                </div>
                                <div class="tramite-doc-accion"><button type="button" class="btn btn-sm btn-light-primary" data-elegir aria-label="Elegir otra imagen de la firma"><x-tramite.icon name="upload" />Elegir otra</button></div>
                            </div>
                        @elseif ($vista)
                            <div class="tramite-doc listo corto" wire:key="listo-{{ md5($datos['nombre'] . $datos['original']) }}">
                                <span class="tramite-doc-icono" aria-hidden="true"><x-tramite.icon name="photo" /></span>
                                <div class="tramite-doc-cuerpo"><div class="tramite-doc-titulo text-break">{{ $datos['nombre'] }}</div><div class="tramite-doc-texto">{{ $datos['original'] }}</div></div>
                                <div class="tramite-doc-accion"><button type="button" class="btn btn-sm btn-light" data-elegir aria-label="Elegir otra imagen de la firma"><x-tramite.icon name="refresh" />Elegir otra</button></div>
                            </div>
                        @else
                            <div class="tramite-doc falta" data-elegir wire:key="falta">
                                <span class="tramite-doc-icono" aria-hidden="true"><x-tramite.icon name="photo-up" /></span>
                                <div class="tramite-doc-cuerpo"><div class="tramite-doc-titulo">Arrastra aquí {{ $firma ? 'la nueva' : 'la imagen de la firma' }}</div>
                                    <div class="tramite-doc-texto">PNG sin fondo, que es lo mejor, o JPG. Hasta 2 MB y al menos 600 × 200 px.{{ $firma ? ' Reemplaza a la actual.' : '' }}</div></div>
                                <div class="tramite-doc-accion"><button type="button" class="btn btn-sm btn-light-primary" id="elegir-firma" data-elegir><x-tramite.icon name="upload" />Elegir imagen</button></div>
                            </div>
                        @endif
                    </div>
                    <div class="tramite-doc falta sube" x-show="subiendo" style="display: none" wire:ignore>
                        <span class="tramite-doc-icono" aria-hidden="true"><x-tramite.icon name="photo-up" /></span>
                        <div class="tramite-doc-cuerpo">
                            <div class="tramite-doc-titulo text-break"><span x-text="archivo"></span></div>
                            <div class="tramite-doc-texto" x-text="progreso < 100 ? 'Subiendo la imagen' : 'Preparándola: se le quita el fondo y se recorta'"></div>
                            <div class="tramite-doc-sube"><progress max="100" value="0" x-bind:value="progreso" x-bind:aria-label="'Subiendo ' + archivo"></progress><span class="cifra" x-text="progreso + ' %'"></span></div>
                        </div>
                        <div class="tramite-doc-accion"><button type="button" class="btn btn-sm btn-light" x-show="progreso < 100" x-on:click="cancelar()" x-bind:disabled="cancelando"><x-tramite.icon name="x" />Cancelar</button></div>
                    </div>
                    {{-- Se cortó la conexión: el servidor no pudo decirlo --}}
                    <p class="tramite-doc-error" role="alert" x-show="fallo" style="display: none" wire:ignore><x-tramite.icon name="alert-circle" /><span><b>No se terminó de subir.</b> Revisa tu conexión y elígela de nuevo.</span></p>
                    <input type="file" class="d-none" accept="image/png,image/jpeg,.png,.jpg,.jpeg" x-ref="entrada" wire:model="imagen" tabindex="-1" aria-hidden="true">
                </div>

                @if ($vista)
                    <div wire:key="preparada">
                        <div class="tramite-muestra mt-5" data-fondo="cuadros" wire:ignore.self>
                            <div class="arriba"><h3 class="tramite-subtitulo-seccion m-0">Cómo quedó</h3>
                                @include('tramite.livewire.personal.subir-firma-fondo')</div>
                            <div class="lienzo" wire:loading.class="opacity-50" wire:target="quitarFondo"><img src="{{ $vista }}" alt="La firma de {{ $persona['nombre'] }}, {{ $datos['fondo'] === 'conservado' ? 'con el fondo de la imagen' : 'sin fondo' }}"></div>
                        </div>
                        @if ($datos['fondo'] !== 'transparente')
                            <div class="mt-3"><x-tramite.casilla al-borde wire:model="quitarFondo" dato="Para firmas escaneadas o fotografiadas sobre papel.">Quitar el fondo blanco</x-tramite.casilla></div>
                        @endif
                        <h3 class="tramite-subtitulo-seccion mt-6">Lo que revisó el sistema</h3>
                        <ul class="tramite-lista con-detalle">
                            @foreach ($revision as [$bien, $titulo, $texto])
                                <li><x-tramite.icon :name="$bien ? 'circle-check' : 'alert-triangle'" :class="$bien ? 'text-success' : 'ojo'" /><span><b>{{ $titulo }}</b><small>{{ $texto }}</small></span></li>
                            @endforeach
                        </ul>
                        <details class="tramite-mas mt-5" wire:ignore.self><summary><x-tramite.icon name="chevron-down" />Cómo debe ser la imagen</summary>
                            <ul class="tramite-lista con-detalle mt-4">
                                @foreach ($como as [$icono, $titulo, $texto])
                                    <li><x-tramite.icon :name="$icono" /><span><b>{{ $titulo }}</b><small>{{ $texto }}</small></span></li>
                                @endforeach
                            </ul>
                        </details>
                    </div>
                @elseif (! $firma)
                    <div wire:key="como">
                        <div class="tramite-asi" role="group" aria-label="Cómo debe ser la imagen">
                            <figure class="si"><div class="lienzo">{!! $garabato !!}</div><figcaption><x-tramite.icon name="check" />Así: PNG sin fondo</figcaption></figure>
                            <figure class="no"><div class="lienzo"><span class="con-fondo">{!! $garabato !!}</span></div><figcaption><x-tramite.icon name="x" />Así no: foto con fondo</figcaption></figure>
                        </div>
                        <ul class="tramite-lista con-detalle mt-6">
                            @foreach ($como as [$icono, $titulo, $texto])
                                <li><x-tramite.icon :name="$icono" /><span><b>{{ $titulo }}</b><small>{{ $texto }}</small></span></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </x-tramite.tarjeta>

            <div>
                <x-tramite.tarjeta titulo="Así se verá en el informe" cuerpo="pt-4" class="tramite-fija">
                    <div class="tramite-cierre" role="img" aria-label="El cierre del informe: {{ $enPapel ? 'la firma va sobre la línea' : 'sin firma cargada, se firma a mano sobre la línea' }}, encima de {{ implode(', ', $pie) }}">
                        <p>{{ \App\Services\Tramite\Informes::CIERRE }}</p>
                        <p>Atentamente,</p>
                        @if ($enPapel)
                            <div class="rubrica con-imagen"><img src="{{ $enPapel }}" alt=""></div>
                        @else
                            <div class="rubrica"><span class="a-mano">Aquí se firma a mano</span></div>
                        @endif
                        <div class="quien">@foreach ($pie as $linea){{ $linea }}@unless ($loop->last)<br>@endunless @endforeach</div>
                    </div>
                    <div class="d-grid gap-2 mt-5">
                        @if ($vista)
                            <x-tramite.boton icono="check" :color="$sirve ? 'primary' : 'light-primary'" wire:click="guardar" cargando="Guardando…" wire:key="guardar">{{ $sirve ? 'Guardar firma' : 'Guardar así' }}</x-tramite.boton>
                            <x-tramite.boton color="light" wire:click="cancelar" cargando="Saliendo…" wire:key="cancelar">Cancelar</x-tramite.boton>
                        @elseif ($firma && $problema === [])
                            <x-tramite.enlace :href="route('tramite.personal.areas')" icono="arrow-left" wire:key="volver">Volver a Personal por área</x-tramite.enlace>
                        @else
                            <button type="button" class="btn btn-primary" disabled wire:key="aun-no"><x-tramite.icon name="check" />Guardar firma</button>
                            <x-tramite.enlace :href="route('tramite.personal.areas')" wire:key="salir">Cancelar</x-tramite.enlace>
                        @endif
                    </div>
                    <p class="tramite-nota-pie">Se guarda en privado, sin enlace público, y se usa solo en los informes de {{ $areas }}. Solo Administración puede cambiarla o quitarla.</p>
                </x-tramite.tarjeta>
            </div>
        </div>
    @endif
</div>
