{{--
    Tarjeta de una constancia para elegirla: su ícono y su color, el nombre, para qué sirve, el costo y los documentos.
    Con href es un enlace; con elegible, un botón que marca si está elegida (aria-pressed); si no, solo se muestra.
    Uso: <x-tramite.tipo-opcion :tipo="$tipo" :href="route('tramite.estudiante.nueva', ['tipo' => $tipo->id_tramite_tipo])" mini />
         <x-tramite.tipo-opcion :tipo="$tipo" elegible :elegida="true" wire:click="elegirTipo(3)" />
    Sin $tipo (vista previa del editor) se pasan nombre, texto, icono, tono, costo y documentos.
--}}
@props([
    'tipo' => null, 'nombre' => null, 'texto' => null, 'icono' => null, 'tono' => null, 'costo' => null, 'documentos' => null,
    'href' => null, 'elegible' => false, 'elegida' => false, 'mini' => false,
])
@php
    $nombre ??= $tipo?->nombre;
    $texto ??= $tipo?->descripcion;
    $icono ??= $tipo?->simbolo;
    $tono ??= $tipo?->tono;
    $costo ??= $tipo?->costo;
    $documentos ??= $tipo?->requisitos?->count();
    $clases = "tramite-tipo {$tono}" . ($elegida ? ' elegida' : '') . ($mini ? ' tramite-tipo-mini' : '') . (! $href && ! $elegible ? ' tramite-tipo-vista' : '');
    $etiqueta = $href ? 'a' : ($elegible ? 'button' : 'div');
@endphp
<{{ $etiqueta }} {{ $attributes->merge(['class' => $clases]) }}
    @if ($href) href="{{ $href }}" @endif
    @if ($elegible) type="button" aria-pressed="{{ $elegida ? 'true' : 'false' }}" @endif>
    <span class="tramite-simbolo tramite-simbolo-lg"><x-tramite.icon :name="$icono" /></span>
    <span class="tramite-tipo-nombre">{{ $nombre }}</span>
    @if (filled($texto))
        <span class="tramite-tipo-texto">{{ $texto }}</span>
    @endif
    <span class="tramite-tipo-pie">
        <span class="tramite-tipo-precio">{{ $costo !== null ? 'S/ ' . number_format((float) $costo, 2) : 'S/ —' }}</span>
        @if ($documentos !== null)
            <span class="d-inline-flex align-items-center gap-1 fs-7">
                <x-tramite.icon name="file-detail" />{{ $documentos === 1 ? '1 documento' : "{$documentos} documentos" }}
            </span>
        @endif
    </span>
    @if ($elegible || $elegida)
        <span class="tramite-tipo-marca" aria-hidden="true"><x-tramite.icon name="check" /></span>
    @endif
</{{ $etiqueta }}>
