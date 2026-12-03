{{-- Buscador de las bandejas. Uso: <x-tramite.buscador wire:model.debounce.400ms="buscar" placeholder="Buscar expediente o estudiante" /> --}}
<div class="d-flex align-items-center position-relative w-100 w-md-275px">
    <x-tramite.icon name="magnifier" class="fs-3 text-gray-500 position-absolute ms-4" />
    <input type="search" autocomplete="off" {{ $attributes->merge(['class' => 'form-control form-control-solid ps-12']) }} />
</div>
