{{-- Correo del login (layouts.acceso). $campo es la propiedad de Livewire; se valida al enviar --}}
@props(['campo', 'ejemplo', 'error' => null])

<div class="fv-row mb-6">
    <label for="{{ $campo }}" class="form-label fs-6 fw-semibold text-gray-900">Correo electrónico</label>
    <input type="email" id="{{ $campo }}" wire:model.defer="{{ $campo }}" autocomplete="username" inputmode="email"
        placeholder="{{ $ejemplo }}"
        class="form-control form-control-lg bg-transparent @if ($error) is-invalid @endif"
        @if ($error) aria-invalid="true" aria-describedby="{{ $campo }}-error" @endif />
    @if ($error)
        <div id="{{ $campo }}-error" class="invalid-feedback d-block">{{ $error }}</div>
    @endif
</div>
