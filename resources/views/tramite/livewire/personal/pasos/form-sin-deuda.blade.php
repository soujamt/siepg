{{-- Contabilidad: el informe de no adeudo, ya lleno con los datos del expediente (App\Services\Tramite\Informes). --}}
<x-tramite.alerta etiqueta="form" tono="turno" icono="file-text" titulo="No tiene deuda: revisa el informe" wire:key="{{ $clave }}"
    texto="El sistema lo llenó con los datos del expediente. Al generarlo pasa a Coordinación Académica.">
    <x-slot name="cuerpo">@include('tramite.livewire.personal.campos-informe')</x-slot>
    <x-slot name="acciones">@include('tramite.livewire.personal.generar-informe', ['boton' => 'Generar informe y enviar a Coordinación'])</x-slot>
</x-tramite.alerta>
