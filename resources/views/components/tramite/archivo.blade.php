{{--
    Un PDF que adjunta el estudiante, en su fila: falta, está subiendo, está listo o no sirve (por qué, y cómo se arregla). Se elige con
    el botón, tocando la fila o arrastrando el archivo encima.

    Uso, en un componente de Livewire con App\Http\Livewire\Tramite\Estudiante\AdjuntaPdf:
      <x-tramite.archivo :requisito="$requisito" :archivo="$archivos[$requisito->codigo] ?? null" :problema="$problemas[$requisito->codigo] ?? null" />

    nombre    cómo se llama la fila; por defecto, el del requisito («Récord académico corregido»)
    ayuda     qué debe cumplir, mientras falta; por defecto, la descripción del requisito. false: nada
    opcional  no dice «Falta», y lo que se adjuntó se puede quitar

    Lo que dibuja el servidor (falta, listo, error) no lleva Alpine y cambia con cada respuesta; por eso cada forma tiene su wire:key.
    «Subiendo» lo dibuja Alpine (tramite-archivo.js) y Livewire no lo toca. El campo del archivo va fuera de los dos: es siempre el mismo
    elemento y sus avisos de la subida llegan.
--}}
@props(['requisito', 'archivo' => null, 'problema' => null, 'nombre' => null, 'ayuda' => null, 'opcional' => false])
@php
    use App\Services\Tramite\AlmacenDocumentos;
    use App\Services\Tramite\Texto;

    $codigo = $requisito->codigo;
    $campo = "archivos.{$codigo}";
    $nombre ??= $requisito->nombre;
    $ayuda ??= $requisito->descripcion;
    $error = $errors->first($campo);
    $nombres = ['el' => Texto::conArticulo($requisito->nombre), 'tu' => Texto::conArticulo($requisito->nombre, 'tu')];
@endphp
<div data-adjunto wire:key="adjunto-{{ $codigo }}" x-data="tramiteArchivo(@js($campo), @js($nombres))" x-on:click="elegir($event)"
    x-on:livewire-upload-start="empieza()" x-on:livewire-upload-progress="avanza($event.detail.progress)"
    x-on:livewire-upload-finish="termina()" x-on:livewire-upload-error="termina(true)"
    x-on:dragover.prevent="arrastra(true)" x-on:dragleave="arrastra(false)" x-on:drop.prevent="suelta($event)">
    <div x-show="! subiendo">
        @if ($problema)
            <div class="tramite-doc falta error" data-elegir wire:key="{{ $codigo }}-problema-{{ md5(implode($problema)) }}">
                <span class="tramite-doc-icono" aria-hidden="true"><x-tramite.icon name="file-alert" /></span>
                <div class="tramite-doc-cuerpo">
                    <div class="tramite-doc-titulo">{{ $nombre }}@unless ($opcional)<x-tramite.badge tono="warning" icono="clock" class="fw-semibold">Falta</x-tramite.badge>@endunless</div>
                    @if ($problema['archivo'] !== '')
                        <div class="tramite-doc-archivo"><span class="nombre">{{ $problema['archivo'] }}</span></div>
                    @endif
                    <p class="tramite-doc-error" role="alert"><x-tramite.icon name="alert-circle" /><span><b>{{ $problema['problema'] }}</b> {{ $problema['arreglo'] }}</span></p>
                </div>
                <div class="tramite-doc-accion">
                    <button type="button" class="btn btn-sm btn-light-primary {{ $error ? 'is-invalid' : '' }}" data-elegir aria-label="Elegir otro archivo: {{ $nombre }}"><x-tramite.icon name="paperclip" />Elegir otro</button>
                </div>
            </div>
        @elseif ($archivo)
            <div class="tramite-doc listo" wire:key="{{ $codigo }}-listo-{{ $archivo->getFilename() }}">
                <span class="tramite-doc-icono" aria-hidden="true"><x-tramite.icon name="file-check" /></span>
                <div class="tramite-doc-cuerpo">
                    <div class="tramite-doc-titulo">{{ $nombre }}<x-tramite.badge tono="success" icono="check" class="fw-semibold">Listo</x-tramite.badge></div>
                    <div class="tramite-doc-archivo"><x-tramite.icon name="file-type-pdf" /><span class="nombre">{{ $archivo->getClientOriginalName() }}</span><span class="peso">· {{ AlmacenDocumentos::tamanoLegible($archivo->getSize()) }}</span></div>
                </div>
                <div class="tramite-doc-accion">
                    <button type="button" class="btn btn-sm btn-light" data-elegir aria-label="Cambiar: {{ $nombre }}"><x-tramite.icon name="refresh" />Cambiar</button>
                    @if ($opcional)
                        <x-tramite.boton color="light" tamano="sm" icono="x" wire:click="quitarArchivo('{{ $codigo }}')" aria-label="Quitar: {{ $nombre }}">Quitar</x-tramite.boton>
                    @endif
                </div>
            </div>
        @else
            <div class="tramite-doc falta {{ $error ? 'error' : '' }}" data-elegir wire:key="{{ $codigo }}-falta-{{ $error ? 'error' : '' }}">
                <span class="tramite-doc-icono" aria-hidden="true"><x-tramite.icon :name="$error ? 'file-alert' : 'file-upload'" /></span>
                <div class="tramite-doc-cuerpo">
                    <div class="tramite-doc-titulo">{{ $nombre }}@unless ($opcional)<x-tramite.badge tono="warning" icono="clock" class="fw-semibold">Falta</x-tramite.badge>@endunless</div>
                    @if (filled($ayuda))
                        <div class="tramite-doc-texto">{{ $ayuda }}</div>
                    @endif
                    @if ($error)
                        <p class="tramite-doc-error" role="alert"><x-tramite.icon name="alert-circle" /><span>{{ $error }}</span></p>
                    @endif
                </div>
                <div class="tramite-doc-accion">
                    <button type="button" class="btn btn-sm btn-light-primary {{ $error ? 'is-invalid' : '' }}" data-elegir aria-label="Elegir archivo: {{ $nombre }}"><x-tramite.icon name="paperclip" />Elegir archivo</button>
                    <span class="tramite-doc-ayuda">o arrástralo aquí</span>
                </div>
            </div>
        @endif
    </div>
    <div class="tramite-doc falta sube" x-show="subiendo" style="display: none" wire:ignore>
        <span class="tramite-doc-icono" aria-hidden="true"><x-tramite.icon name="file-upload" /></span>
        <div class="tramite-doc-cuerpo">
            <div class="tramite-doc-titulo">{{ $nombre }}<x-tramite.badge icono="upload" class="fw-semibold">Subiendo</x-tramite.badge></div>
            <div class="tramite-doc-archivo"><x-tramite.icon name="file-type-pdf" /><span class="nombre" x-text="archivo"></span></div>
            <div class="tramite-doc-sube"><progress max="100" value="0" x-bind:value="progreso" x-bind:aria-label="'Subiendo ' + archivo"></progress><span class="cifra" x-text="progreso + ' %'"></span></div>
        </div>
        <div class="tramite-doc-accion">
            <button type="button" class="btn btn-sm btn-light" x-show="progreso < 100" x-on:click="cancelar()" x-bind:disabled="cancelando" aria-label="Cancelar la subida: {{ $nombre }}"><x-tramite.icon name="x" />Cancelar</button>
        </div>
    </div>
    {{-- Se cortó la conexión: el servidor no pudo decirlo --}}
    <p class="tramite-doc-error" role="alert" x-show="fallo" style="display: none" wire:ignore><x-tramite.icon name="alert-circle" /><span><b>No se terminó de subir.</b> Revisa tu conexión y elígelo de nuevo.</span></p>
    <input type="file" class="d-none" accept="application/pdf,.pdf" x-ref="entrada" wire:model="{{ $campo }}" tabindex="-1" aria-hidden="true" />
</div>
