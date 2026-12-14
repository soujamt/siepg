{{-- Anular, aparte de los pasos de la ruta, dentro del recuadro "Te toca" (detalle-expediente). Usa $expediente. --}}
@can('anular', $expediente)
    <div class="tramite-ahora-aparte d-flex flex-wrap align-items-center gap-3">
        <span class="tramite-sub fs-7 me-auto">Si el trámite no debe continuar, puedes anularlo.</span>
        <x-tramite.boton color="light-danger" tamano="sm" icono="minus-circle" wire:click="abrir('anular')">Anular expediente</x-tramite.boton>
    </div>
@endcan
