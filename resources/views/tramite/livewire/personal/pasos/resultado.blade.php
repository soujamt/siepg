{{-- Lo que acaba de hacer y cuál sigue; o que otra persona se le adelantó (App\Services\Tramite\ResultadoPaso, en $resultado). --}}
@php
    use App\Services\Tramite\Colas;

    $siguiente = $resultado->siguiente;
@endphp
<x-tramite.alerta :tono="$resultado->hecho ? 'exito' : 'neutro'" icono="users" :titulo="$resultado->titulo" :texto="$resultado->texto"
    :reciente="$resultado->hecho" wire:key="{{ $clave }}">
    @if ($resultado->informe || ! $siguiente)
        <x-slot name="botones">
            @if ($resultado->informe)
                <x-tramite.enlace :href="route('tramite.personal.informe.pdf', $resultado->informe)" icono="eye" color="light-primary" target="_blank" rel="noopener">Ver el informe</x-tramite.enlace>
            @endif
            @unless ($siguiente)
                <x-tramite.enlace :href="$regreso['url']" icono="arrow-left">{{ $regreso['texto'] }}</x-tramite.enlace>
            @endunless
        </x-slot>
    @endif
    @if ($siguiente)
        <x-slot name="queda">Te {{ $siguiente['cantidad'] === 1 ? 'queda' : 'quedan' }} <b class="cifra">{{ $siguiente['cantidad'] }}</b> {{ $resultado->quedan() }}</x-slot>
        <x-slot name="pie">
            <x-tramite.enlace :href="$regreso['url']" icono="arrow-left">{{ $regreso['texto'] }}</x-tramite.enlace>
            <x-tramite.enlace :href="route('tramite.personal.expediente', [$siguiente['expediente'], 'desde' => Colas::COLAS[$siguiente['clave']][2]])"
                icono="arrow-right" al-final color="primary"><span>Siguiente: {{ $siguiente['expediente']->nombreEstudiante() }}</span></x-tramite.enlace>
        </x-slot>
    @endif
</x-tramite.alerta>
