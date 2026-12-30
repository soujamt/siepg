{{-- Coordinación: el informe para Dirección. Antes de firmarlo confirma que no le falta nada; si le falta, desde aquí lo observa. --}}
@php($base = $expediente->informes->where('clase', \App\Enums\Tramite\ClaseInforme::NoAdeudo)->last())
<x-tramite.alerta etiqueta="form" tono="turno" icono="file-text" titulo="Genera el informe para Dirección" wire:key="{{ $clave }}"
    :texto="new \Illuminate\Support\HtmlString('Contabilidad informó que <b>no tiene deuda</b>. Al generarlo pasa a Secretaría Académica.')">
    <x-slot name="cuerpo">
        @if ($base)
            <h3 class="form-label fs-6 fw-semibold text-gray-900 mb-2">Se basa en</h3>
            <div class="mb-5">
                <x-tramite.documento :nombre="$base->clase->titulo()" icono="file-text" :href="Gate::allows('view', $base) ? route('tramite.personal.informe.pdf', $base) : null">
                    <span class="text-nowrap">N°&nbsp;{{ $base->numero }}</span> · {{ $base->area?->nombre }} · <x-tramite.fecha :de="$base->fecha" :hora="false" /></x-tramite.documento>
            </div>
        @endif
        @include('tramite.livewire.personal.campos-informe')
    </x-slot>
    <x-slot name="acciones">@include('tramite.livewire.personal.generar-informe', ['boton' => 'Generar informe y enviar a Secretaría'])</x-slot>
</x-tramite.alerta>
