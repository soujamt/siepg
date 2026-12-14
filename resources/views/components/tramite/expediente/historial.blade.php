{{--
    Historial del expediente, del más reciente al primero. Muestra los últimos y "Ver todo el historial" abre el resto.
    Uso: <x-tramite.expediente.historial :expediente="$expediente" />

    Abrir o cerrar solo cambia una clase del contenedor; wire:ignore.self hace que Livewire, al volver a dibujar
    el detalle, actualice los movimientos pero no esa clase (el historial no se cierra solo).
--}}
@props(['expediente', 'visibles' => 5])
@php
    $movimientos = $expediente->movimientos->sortByDesc('id_tramite_movimiento')->values();
    $ocultos = $movimientos->count() - $visibles;
@endphp
<x-tramite.tarjeta titulo="Historial" :subtitulo="$movimientos->count() === 1 ? '1 movimiento' : $movimientos->count() . ' movimientos'" icono="history" tono="tono-gris">
    <div class="tramite-historial" wire:ignore.self>
        <div class="tramite-movimientos">
            @foreach ($movimientos as $movimiento)
                <x-tramite.movimiento :movimiento="$movimiento" wire:key="movimiento-{{ $movimiento->id_tramite_movimiento }}"
                    :class="$loop->index >= $visibles ? 'tramite-historial-extra' : ''" />
            @endforeach
        </div>
        @if ($ocultos > 0)
            <button type="button" class="btn btn-sm btn-light btn-active-light-primary fw-semibold w-100 mt-4" x-data
                x-on:click="$el.closest('.tramite-historial').classList.toggle('tramite-historial-todo')">
                <span class="tramite-historial-mas">Ver todo el historial ({{ $ocultos }} más)</span>
                <span class="tramite-historial-menos">Ver menos</span>
            </button>
        @endif
    </div>
</x-tramite.tarjeta>
