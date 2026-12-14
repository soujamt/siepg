{{--
    Tarjeta de un expediente en Mis trámites: la constancia con su color, el estado, el avance por etapas
    y qué pasa ahora, con el enlace al detalle. Usa tipo, constancia y (para un anulado) evaluaciones.area.
    Uso: <x-tramite.expediente.mi-tramite :expediente="$expediente" />
--}}
@props(['expediente'])
@php
    $ahora = \App\Services\Tramite\AhoraEstudiante::de($expediente);
    $tipo = $expediente->tipo;
@endphp
<div class="card card-flush tramite-mi-tramite {{ $tipo->tono }} mb-5">
    <div class="card-body p-6 p-lg-8">
        <div class="d-flex flex-wrap align-items-center gap-4">
            <span class="tramite-simbolo tramite-simbolo-lg"><x-tramite.icon :name="$tipo->simbolo" /></span>
            <div class="flex-grow-1 min-w-0">
                <h3 class="fs-4 fw-bold text-gray-900 mb-0">{{ $tipo->nombre }}</h3>
                <div class="tramite-sub fs-7 fw-semibold">{{ $expediente->codigo }} · enviada el {{ $expediente->created_at->format('d/m/Y') }}</div>
            </div>
            <x-tramite.estado :estado="$expediente->estado" class="fs-6" />
        </div>

        <x-tramite.expediente.avance :expediente="$expediente" class="mt-6" />

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-4 mt-5">
            <div class="fs-6 text-gray-900 d-flex align-items-start gap-2">
                <x-tramite.icon :name="$ahora->icono" class="fs-3 {{ $ahora->tono }} tramite-texto flex-none" />
                <span><span class="fw-bold">{{ $ahora->prefijo($expediente) }}</span> {{ $ahora->corto }}</span>
            </div>
            <a href="{{ route('tramite.estudiante.expediente', $expediente) }}"
                class="btn btn-sm {{ $ahora->leToca ? 'btn-danger' : 'btn-light-primary' }} fw-semibold d-inline-flex align-items-center gap-2">
                {{ $ahora->leToca ? 'Ver qué hacer' : 'Ver mi trámite' }}<x-tramite.icon name="chevron-right" />
            </a>
        </div>
    </div>
</div>
