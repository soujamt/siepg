{{-- Botón del login: muestra "Verificando…" mientras corre $accion (el login espera 3 segundos) --}}
@props(['accion'])

<button type="submit" class="btn btn-primary btn-lg w-100 fw-semibold" wire:loading.attr="disabled"
    wire:target="{{ $accion }}">
    <span wire:loading.remove wire:target="{{ $accion }}">Ingresar</span>
    <span wire:loading wire:target="{{ $accion }}">
        Verificando…
        <span class="spinner-border spinner-border-sm align-middle ms-2" aria-hidden="true"></span>
    </span>
</button>
