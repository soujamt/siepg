{{-- Lo que pasa ahora, sin nada que hacer: qué oficina lo tiene, lo que acaba de enviar o que ya recibió su constancia. --}}
<x-tramite.alerta :tono="$ahora->tono" :icono="$ahora->icono" :titulo="$ahora->titulo" :texto="$ahora->texto" :reciente="$reciente" wire:key="{{ $clave }}-{{ $reciente ? 'recien' : '' }}">
    @if ($expediente->estado === \App\Enums\Tramite\EstadoExpediente::Entregado)
        <x-slot name="botones">
            <x-tramite.enlace :href="route('tramite.estudiante.nueva')" icono="file-plus">Pedir otra constancia</x-tramite.enlace>
        </x-slot>
    @endif
</x-tramite.alerta>
