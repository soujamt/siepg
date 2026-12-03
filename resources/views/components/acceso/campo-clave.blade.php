{{-- Contraseña del login (layouts.acceso), con botón para verla: lo maneja el script del layout --}}
@props(['campo', 'error' => null])

<div class="fv-row mb-8">
    <label for="{{ $campo }}" class="form-label fs-6 fw-semibold text-gray-900">Contraseña</label>
    <div class="acceso-clave position-relative">
        <input type="password" id="{{ $campo }}" wire:model.defer="{{ $campo }}" autocomplete="current-password"
            class="form-control form-control-lg bg-transparent pe-15 @if ($error) is-invalid @endif"
            @if ($error) aria-invalid="true" aria-describedby="{{ $campo }}-error" @endif />
        <button type="button" data-acceso-ver-clave aria-controls="{{ $campo }}" aria-pressed="false"
            aria-label="Mostrar contraseña"
            class="btn btn-sm btn-icon btn-active-color-gray-900 position-absolute translate-middle top-50 end-0 me-n2 text-gray-700">
            <svg class="ojo-abierto" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                <circle cx="12" cy="12" r="3" />
            </svg>
            <svg class="ojo-cerrado" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c6.4 0 10 8 10 8a18.5 18.5 0 0 1-2.16 3.19" />
                <path d="M6.61 6.61A13.53 13.53 0 0 0 2 12s3.6 8 10 8a9.74 9.74 0 0 0 5.39-1.61" />
                <path d="M14.12 14.12a3 3 0 1 1-4.24-4.24" />
                <path d="m2 2 20 20" />
            </svg>
        </button>
    </div>
    @if ($error)
        <div id="{{ $campo }}-error" class="invalid-feedback d-block">{{ $error }}</div>
    @endif
</div>
