{{-- Mensaje cuando una lista no tiene resultados. Uso: <x-tramite.vacio icono="folder">No hay expedientes.</x-tramite.vacio> --}}
@props(['icono' => 'magnifier'])
<div {{ $attributes->merge(['class' => 'd-flex flex-column align-items-center text-center py-10 gap-3']) }}>
    <x-tramite.icon :name="$icono" class="fs-3x text-gray-400" />
    <span class="fs-6 fw-semibold text-gray-600">{{ $slot }}</span>
</div>
