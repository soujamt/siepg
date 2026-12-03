{{--
    Tarjeta de Metronic con título y subtítulo.

    Uso:
      <x-tramite.tarjeta titulo="Documentos" subtitulo="Guardados en privado">
          ...
          <x-slot name="herramientas"><x-tramite.estado :estado="$expediente->estado" /></x-slot>
      </x-tramite.tarjeta>
--}}
@props(['titulo', 'subtitulo' => null])
<div {{ $attributes->merge(['class' => 'card card-flush mb-5']) }}>
    <div class="card-header pt-5 min-h-50px">
        <div class="card-title flex-column">
            <h3 class="fw-bold fs-5 mb-0">{{ $titulo }}</h3>
            @if ($subtitulo)
                <span class="text-gray-500 fs-7 fw-semibold mt-1">{{ $subtitulo }}</span>
            @endif
        </div>
        @isset($herramientas)
            <div class="card-toolbar">{{ $herramientas }}</div>
        @endisset
    </div>
    <div class="card-body pt-3">
        {{ $slot }}
    </div>
</div>
