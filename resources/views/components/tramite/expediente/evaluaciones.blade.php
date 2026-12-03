{{--
    Estado de cada área que revisa el expediente. Antes de recibirlo, muestra las áreas del tipo como "Aún no derivado".
    Uso: <x-tramite.expediente.evaluaciones :expediente="$expediente" />  (usa evaluaciones.area y tipo.areas)
--}}
@props(['expediente'])
@php
    $evaluaciones = $expediente->evaluaciones->sortBy(fn ($e) => $e->area->evalua ? 1 : 0);
    $sinDerivar = $expediente->recibido_at
        ? collect()
        : $expediente->tipo->areas->reject(fn ($a) => $evaluaciones->contains('id_tramite_area', $a->id_tramite_area));
    $total = $evaluaciones->count() + $sinDerivar->count();
@endphp
<x-tramite.tarjeta titulo="Evaluaciones" :subtitulo="$total > 1 ? 'Cada área tiene su propio estado' : 'La revisa una sola área'">
    @foreach ($evaluaciones as $evaluacion)
        <div class="py-3 {{ $loop->last && $sinDerivar->isEmpty() ? '' : 'border-bottom border-gray-200 border-bottom-dashed' }}">
            <div class="d-flex flex-stack gap-2">
                <span class="fw-bold text-gray-800">{{ $evaluacion->area->nombre }}</span>
                <x-tramite.estado :estado="$evaluacion->estado" />
            </div>
            @if ($evaluacion->evaluado_at && $evaluacion->estado !== \App\Enums\Tramite\EstadoEvaluacion::Pendiente)
                <div class="text-muted fs-7 mt-1">{{ $evaluacion->cargo }} · {{ $evaluacion->evaluado_at->format('d/m/Y H:i') }}</div>
            @elseif ($evaluacion->veces_observado > 0)
                <div class="text-muted fs-7 mt-1">Corregido por el estudiante: vuelve a evaluar</div>
            @endif
            @if ($evaluacion->estado === \App\Enums\Tramite\EstadoEvaluacion::Observado)
                <div class="d-flex gap-2 bg-light-danger rounded p-3 mt-2 text-gray-800">
                    <x-tramite.icon name="info-circle" class="fs-4 text-danger mt-1" />
                    <span>{{ $evaluacion->observacion }}</span>
                </div>
            @endif
        </div>
    @endforeach
    @foreach ($sinDerivar as $area)
        <div class="d-flex flex-stack py-3 {{ $loop->last ? '' : 'border-bottom border-gray-200 border-bottom-dashed' }}">
            <span class="fw-bold text-gray-800">{{ $area->nombre }}</span>
            <span class="badge badge-light text-gray-700 fw-bold">Aún no derivado</span>
        </div>
    @endforeach
</x-tramite.tarjeta>
