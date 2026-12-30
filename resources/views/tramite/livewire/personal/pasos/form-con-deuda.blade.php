{{-- Contabilidad: cuánto falta en cada ciclo (App\Services\Tramite\CuadroDeuda) y el número y la fecha de su informe. --}}
<x-tramite.alerta etiqueta="form" tono="turno" icono="cash" titulo="Tiene deuda: anota cuánto falta en cada ciclo" wire:key="{{ $clave }}"
    :texto="$corto . ' verá estos ciclos en su trámite' . (\App\Services\Tramite\ResultadoPaso::tieneCorreo($expediente) ? ' y por correo' : '') . ', y el expediente esperará a que pague. También se genera el informe de verificación de pagos.'">
    <x-slot name="cuerpo">
        @include('tramite.livewire.personal.cuadro-deuda')
        @include('tramite.livewire.personal.campos-informe')
    </x-slot>
    <x-slot name="acciones">@include('tramite.livewire.personal.generar-informe', ['boton' => 'Registrar deuda y generar informe', 'icono' => 'cash', 'color' => 'danger'])</x-slot>
</x-tramite.alerta>
