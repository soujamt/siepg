{{-- Secretaría: la constancia está firmada y espera que la recojan. --}}
<x-tramite.alerta tono="turno" icono="package" titulo="Está firmada y lista para entregar" wire:key="{{ $clave }}"
    :texto="(\App\Services\Tramite\ResultadoPaso::tieneCorreo($expediente) ? $corto . ' ya recibió el correo para venir a recogerla.' : $corto . ' lo ve en su trámite: no tiene un correo registrado.') . ' Cuando venga, registra quién la recibe.'">
    <x-slot name="acciones">
        <x-tramite.boton icono="package" wire:click="abrir('entregar')">Registrar entrega</x-tramite.boton>
    </x-slot>
</x-tramite.alerta>
