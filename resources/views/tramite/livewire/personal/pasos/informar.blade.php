{{-- Coordinación: el informe para Dirección, si cerró su formulario (se abre solo). --}}
<x-tramite.alerta tono="turno" icono="file-text" titulo="Genera el informe para Dirección" wire:key="{{ $clave }}"
    texto="La revisión académica está aprobada y Contabilidad informó que no tiene deuda. Con tu informe, Secretaría genera la constancia.">
    <x-slot name="acciones">
        <x-tramite.boton color="light-danger" icono="message-report" wire:click="abrir('observar')">Observar</x-tramite.boton>
        <x-tramite.boton icono="file-text" wire:click="abrir('informe')">Hacer el informe</x-tramite.boton>
    </x-slot>
</x-tramite.alerta>
