{{--
    Selector de archivo con subida de Livewire 2 y barra de progreso. También recibe el PDF arrastrado encima.

    Uso:
      <x-tramite.archivo wire:model="solicitud" :archivo="$solicitud" />
      <x-tramite.archivo wire:model="archivos.record" :archivo="$archivos['record'] ?? null" grande />

    Props:
      archivo  el archivo ya subido (TemporaryUploadedFile) para mostrar su nombre y tamaño
      acepta   tipos permitidos en el diálogo (por defecto PDF)
      detalle  texto de ayuda cuando no hay archivo
      campo    nombre del error de validación; por defecto, el del wire:model
      grande   sin archivo, una zona amplia para arrastrar el PDF (el asistente de la solicitud)

    Al terminar de subir, la zona pasa a ser la ficha del archivo. Cada diseño lleva su wire:key para que Livewire
    lo reemplace en vez de transformar uno en el otro: si no, Alpine seguiría aplicando a cada elemento el x-show
    que tenía antes y el indicador quedaría al revés ("100%" girando). El campo del archivo va fuera de los dos
    diseños (las etiquetas lo abren con "for"), así es siempre el mismo y su aviso "livewire-upload-finish" llega.
--}}
@props(['archivo' => null, 'acepta' => '.pdf,application/pdf', 'detalle' => 'PDF de hasta 5 MB', 'campo' => null, 'grande' => false])
@php
    $campo = $campo ?? $attributes->wire('model')->value();
    $conError = $campo && $errors->has($campo);
    $nombre = null;
    $tamano = null;
    if ($archivo && method_exists($archivo, 'getClientOriginalName')) {
        $nombre = $archivo->getClientOriginalName();
        $bytes = $archivo->getSize();
        $tamano = $bytes >= 1048576 ? number_format($bytes / 1048576, 2) . ' MB' : max(1, round($bytes / 1024)) . ' KB';
    }
    $zona = $grande && ! $nombre;
    $idEntrada = $attributes->get('id') ?? 'archivo-'.Str::slug($attributes->wire('model')->value() ?: Str::random(8));
@endphp
<div x-data="{ subiendo: false, progreso: 0, encima: false }" x-on:livewire-upload-start="subiendo = true; progreso = 0"
    x-on:livewire-upload-finish="subiendo = false" x-on:livewire-upload-progress="progreso = $event.detail.progress"
    x-on:livewire-upload-error="subiendo = false; $toast('error', 'No se pudo subir el archivo. Intenta nuevamente.')"
    x-on:dragover.prevent="encima = true" x-on:dragleave.prevent="encima = false"
    x-on:drop.prevent="encima = false; if ($event.dataTransfer.files.length) { $refs.entrada.files = $event.dataTransfer.files; $refs.entrada.dispatchEvent(new Event('change', { bubbles: true })) }">
    @if ($zona)
        <label for="{{ $idEntrada }}" wire:key="{{ $idEntrada }}-zona" class="tramite-subir {{ $conError ? 'con-error' : '' }}" x-bind:class="{ 'encima': encima }">
            <x-tramite.icon name="file-plus" />
            <span class="fs-5 fw-bold text-gray-900" x-show="!subiendo">Arrastra aquí el PDF</span>
            <span class="fs-7 tramite-sub" x-show="!subiendo">o</span>
            <span class="btn btn-sm btn-primary fw-semibold" x-show="!subiendo">Elegir archivo</span>
            <span class="fs-8 tramite-sub" x-show="!subiendo">{{ $detalle }}</span>
            <span class="w-100 mw-300px" x-show="subiendo" style="display: none;">
                <span class="d-flex align-items-center justify-content-center gap-2 fs-6 fw-bold text-gray-900 mb-2">
                    <span class="spinner-border spinner-border-sm text-primary"></span>Subiendo <span x-text="progreso + '%'"></span>
                </span>
                <span class="progress h-6px bg-light-primary d-flex">
                    <span class="progress-bar bg-primary" role="progressbar" x-bind:style="'width: ' + progreso + '%'"></span>
                </span>
            </span>
        </label>
    @else
        <label for="{{ $idEntrada }}" wire:key="{{ $idEntrada }}-ficha" x-bind:class="{ 'border-primary': encima }"
            class="tramite-documento d-flex align-items-center gap-4 p-4 rounded border border-dashed cursor-pointer mb-0 {{ $conError ? 'border-danger bg-light-danger' : ($nombre ? 'border-success bg-light-success' : 'border-gray-300') }}">
            <img src="{{ asset('assets-tramite/media/svg/files/pdf.svg') }}" class="w-35px theme-light-show" alt="" />
            <img src="{{ asset('assets-tramite/media/svg/files/pdf-dark.svg') }}" class="w-35px theme-dark-show" alt="" />
            <div class="flex-grow-1 min-w-0">
                @if ($nombre)
                    <div class="fw-bold text-gray-800 text-truncate">{{ $nombre }}</div>
                    <div class="text-muted fs-7">PDF · {{ $tamano }}</div>
                @else
                    <div class="fw-semibold text-gray-700">Selecciona un archivo</div>
                    <div class="text-muted fs-7">{{ $detalle }}</div>
                @endif
                <div class="progress h-5px mt-2 bg-light-primary" x-show="subiendo" style="display: none;">
                    <div class="progress-bar bg-primary" role="progressbar" x-bind:style="'width: ' + progreso + '%'"></div>
                </div>
            </div>
            <span class="btn btn-sm btn-light-primary fw-semibold d-inline-flex align-items-center gap-2"
                x-bind:class="{ 'disabled': subiendo }">
                <span x-show="!subiendo" class="d-inline-flex align-items-center gap-2">
                    <x-tramite.icon :name="$nombre ? 'refresh-cw' : 'arrow-to-top'" class="fs-4 p-0" />
                    {{ $nombre ? 'Cambiar' : 'Elegir' }}
                </span>
                <span x-show="subiendo" style="display: none;" class="d-inline-flex align-items-center gap-2">
                    <span class="spinner-border spinner-border-sm"></span>
                    <span x-text="progreso + '%'"></span>
                </span>
            </span>
        </label>
    @endif
    <input type="file" class="d-none" accept="{{ $acepta }}" x-ref="entrada" wire:key="{{ $idEntrada }}-entrada" {{ $attributes->merge(['id' => $idEntrada]) }} />
</div>
