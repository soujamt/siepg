{{-- lo que le queda por llevar del ciclo I, segun las notas que se van escribiendo --}}
<div class="alert bg-light-{{ $resumen['color'] }} border border-3 border-{{ $resumen['color'] }} d-flex align-items-center p-5 mb-5">
    <i class="ki-outline ki-information-5 fs-2qx me-4 text-{{ $resumen['color'] }}"></i>
    <div class="d-flex flex-column">
        <span class="fw-bold fs-5">{{ $resumen['titulo'] }}</span>
        <span class="fs-6 text-gray-800">{{ $resumen['texto'] }}</span>
    </div>
</div>
