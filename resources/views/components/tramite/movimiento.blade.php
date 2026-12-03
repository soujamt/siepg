{{--
    Un movimiento del historial: ícono y color de la acción (AccionMovimiento), qué pasó, quién y cuándo.
    Con enlace, muestra también el número del expediente (actividad reciente del inicio) y la hora relativa.
    Uso: <x-tramite.movimiento :movimiento="$movimiento" />
         <x-tramite.movimiento :movimiento="$movimiento" :enlace="route(...)" />  (usa movimiento.expediente)
--}}
@props(['movimiento', 'enlace' => null])
@php
    $accion = $movimiento->accion;
    $color = $accion->color();
    // secondary es casi blanco en Metronic: la anulación va en gris
    [$fondo, $tinta] = $color === 'secondary' ? ['bg-gray-200', 'text-gray-600'] : ["bg-light-{$color}", "text-{$color}"];
    $fecha = $movimiento->created_at;
@endphp
<div {{ $attributes->merge(['class' => 'tramite-movimiento']) }}>
    <span class="tramite-movimiento-icono {{ $fondo }}">
        <x-tramite.icon :name="$accion->icono()" class="{{ $tinta }}" />
    </span>
    <div class="min-w-0 flex-grow-1">
        <div class="d-flex flex-wrap align-items-baseline column-gap-2">
            <span class="fw-bold text-gray-900">{{ $accion->etiqueta() }}</span>
            @if ($enlace)
                <a href="{{ $enlace }}" class="fw-bold fs-7">{{ $movimiento->expediente->codigo }}</a>
            @endif
            <span class="text-muted fs-8 fw-semibold ms-auto text-nowrap" title="{{ $fecha->format('d/m/Y H:i') }}">
                {{ $enlace ? $fecha->diffForHumans() : $fecha->format('d/m/Y H:i') }}</span>
        </div>
        <div class="text-gray-700 fs-7">{{ $movimiento->descripcion }}</div>
        <div class="text-gray-500 fs-8 fw-semibold mt-1">{{ \App\Services\Tramite\Texto::titulo($movimiento->actor) }}</div>
    </div>
</div>
