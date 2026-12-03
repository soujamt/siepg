{{--
    Selector de archivo con subida de Livewire 2 y barra de progreso.

    Uso:
      <x-tramite.archivo wire:model="solicitud" :archivo="$solicitud" />

    Props:
      archivo  el archivo ya subido (TemporaryUploadedFile) para mostrar su nombre y tamaño
      acepta   tipos permitidos en el diálogo (por defecto PDF)
      detalle  texto de ayuda cuando no hay archivo
      campo    nombre del error de validación; por defecto, el del wire:model
--}}
@props(['archivo' => null, 'acepta' => '.pdf,application/pdf', 'detalle' => 'PDF de hasta 5 MB', 'campo' => null])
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
@endphp
<div x-data="{ subiendo: false, progreso: 0 }" x-on:livewire-upload-start="subiendo = true; progreso = 0"
    x-on:livewire-upload-finish="subiendo = false" x-on:livewire-upload-progress="progreso = $event.detail.progress"
    x-on:livewire-upload-error="subiendo = false; $toast('error', 'No se pudo subir el archivo. Intenta nuevamente.')">
    <label
        class="tramite-documento d-flex align-items-center gap-4 p-4 rounded border border-dashed cursor-pointer mb-0 {{ $conError ? 'border-danger bg-light-danger' : ($nombre ? 'border-success bg-light-success' : 'border-gray-300') }}">
        <img src="{{ asset('assets-tramite/media/svg/files/pdf.svg') }}" class="w-35px theme-light-show" alt="" />
        <img src="{{ asset('assets-tramite/media/svg/files/pdf-dark.svg') }}" class="w-35px theme-dark-show" alt="" />
        <div class="flex-grow-1 min-w-0">
            @if ($nombre)
                <div class="fw-bold text-gray-800 text-truncate">{{ $nombre }}</div>
                <div class="text-muted fs-7">{{ $tamano }}</div>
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
        <input type="file" class="d-none" accept="{{ $acepta }}" {{ $attributes }} />
    </label>
</div>
