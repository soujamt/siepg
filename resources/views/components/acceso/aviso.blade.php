{{-- Por qué no se pudo iniciar sesión (el mensaje que deja el componente en la sesión) --}}
@props(['mensaje'])

<div class="d-flex align-items-start gap-4 bg-light-danger rounded border-danger border border-dashed p-5 mb-8"
    role="alert">
    <svg class="text-danger flex-shrink-0 mt-1" width="22" height="22" viewBox="0 0 24 24" fill="none"
        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="12" cy="12" r="10" />
        <path d="M12 8v4" />
        <path d="M12 16h.01" />
    </svg>
    <div>
        <div class="fs-6 fw-bold text-gray-900">No pudimos iniciar sesión</div>
        <div class="fs-6 text-gray-800">{{ $mensaje }}</div>
    </div>
</div>
