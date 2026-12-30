{{--
    Contraseña del ingreso (layouts.acceso), con botón para verla.
    El contenido es un enlace que se ve a la altura de la etiqueta («Olvidé mi contraseña»), pero con Tab se llega a él después
    del campo.
--}}
@props(['campo', 'error' => null])
@php($enlace = trim($slot))
<div class="mb-8 {{ filled($enlace) ? 'acceso-con-enlace' : '' }}">
    <label for="{{ $campo }}" class="form-label fs-6 fw-semibold text-gray-900">Contraseña</label>
    <x-acceso.clave :id="$campo" wire:model.defer="{{ $campo }}" autocomplete="current-password" :error="filled($error)"
        :aria-invalid="$error ? 'true' : null" :aria-describedby="$error ? $campo . '-error' : null" />
    {{ $slot }}
    @if ($error)
        <div id="{{ $campo }}-error" class="invalid-feedback d-block">{{ $error }}</div>
    @endif
</div>
