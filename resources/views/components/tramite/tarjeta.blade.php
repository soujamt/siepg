{{--
    Tarjeta de Metronic con título y subtítulo.

    Uso:
      <x-tramite.tarjeta titulo="Documentos" subtitulo="Guardados en privado">
          ...
          <x-slot name="herramientas"><x-tramite.estado :estado="$expediente->estado" /></x-slot>
      </x-tramite.tarjeta>

    Con icono (Boxicons) y tono (.tono-*), la cabecera lleva el ícono en su caja de color.
--}}
@props(['titulo', 'subtitulo' => null, 'icono' => null, 'tono' => 'tono-azul'])
<div {{ $attributes->merge(['class' => 'card card-flush mb-5']) }}>
    <div class="card-header pt-5 min-h-50px {{ $icono ? 'flex-nowrap align-items-center gap-4' : '' }}">
        @if ($icono)
            <span class="tramite-simbolo tramite-simbolo-sm {{ $tono }}"><x-tramite.icon :name="$icono" /></span>
        @endif
        <div class="card-title flex-column {{ $icono ? 'flex-grow-1 min-w-0' : '' }}">
            <h3 class="fw-bold fs-5 mb-0">{{ $titulo }}</h3>
            @if ($subtitulo)
                <span class="tramite-sub fs-7 fw-semibold mt-1">{{ $subtitulo }}</span>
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
