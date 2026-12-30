{{-- Secretaría: generar la constancia. La que lleva un dato escrito a mano se genera desde su formulario, que se abre solo. --}}
<x-tramite.alerta tono="turno" icono="file-certificate" titulo="Genera la constancia" wire:key="{{ $clave }}"
    texto="Los dos informes son favorables. Sale con los datos de SIEPG y el siguiente número del año.">
    <x-slot name="cuerpo">@include('tramite.livewire.personal.favorables')</x-slot>
    <x-slot name="acciones">
        @if ($aManoCampos)
            <x-tramite.boton icono="file-certificate" wire:click="abrir('constancia')">Generar constancia</x-tramite.boton>
        @else
            <x-tramite.boton color="light-primary" icono="eye" wire:click="vistaPreviaConstancia" cargando="Armando…">Vista previa</x-tramite.boton>
            <x-tramite.boton-pregunta accion="generarConstancia" icono="file-certificate" cargando="Generando…" pregunta="¿Generar la constancia?"
                texto="Se le asignará el siguiente número del año y quedará en firma." si="Sí, generar">Generar constancia</x-tramite.boton-pregunta>
        @endif
    </x-slot>
</x-tramite.alerta>
