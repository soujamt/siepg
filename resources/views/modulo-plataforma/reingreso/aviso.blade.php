{{-- aviso para el alumno que reingresó --}}
@if ($aviso)
    <div class="alert bg-light-{{ $aviso['color'] }} border border-3 border-{{ $aviso['color'] }} d-flex align-items-center p-5 mb-5">
        <i class="ki-outline ki-information-5 fs-2qx me-4 text-{{ $aviso['color'] }}"></i>
        <div class="d-flex flex-column">
            <span class="fw-bold fs-5">{{ $aviso['titulo'] }}</span>
            <span class="fs-6 text-gray-800">{{ $aviso['texto'] }}</span>
        </div>
    </div>
@endif
