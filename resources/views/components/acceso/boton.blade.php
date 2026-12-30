{{-- El botón grande de los ingresos y del registro: mientras corre $accion dice $cargando (el ingreso espera 3 segundos) --}}
@props(['accion', 'cargando' => 'Ingresando…'])
<button type="submit" {{ $attributes->class(['btn btn-primary btn-lg w-100 fw-semibold']) }} wire:loading.attr="disabled" wire:target="{{ $accion }}">
    <span wire:loading.remove wire:target="{{ $accion }}">{{ filled(trim($slot)) ? $slot : 'Ingresar' }}</span>
    <span wire:loading wire:target="{{ $accion }}">
        {{ $cargando }}
        <span class="spinner-border spinner-border-sm align-middle ms-2" aria-hidden="true"></span>
    </span>
</button>
