{{--
    Revisiones del expediente, en el orden de la ruta: la académica de Coordinación y la de pagos de Contabilidad.
    Antes de que Secretaría lo reciba, aparecen como "Aún no empieza". Si Secretaría lo observó al recibirlo, va primero.
    Uso: <x-tramite.expediente.evaluaciones :expediente="$expediente" />  (usa evaluaciones.area)
--}}
@props(['expediente'])
@php
    use App\Enums\Tramite\EstadoEvaluacion;
    use App\Models\Tramite\Area;
    use App\Services\Tramite\Ruta;

    $recepcion = $expediente->revisionDe(Area::SECRETARIA);
    $filas = collect(array_keys(Ruta::REVISIONES))->map(fn (string $codigo) => [Ruta::revision($codigo), $expediente->revisionDe($codigo), $codigo]);
    if ($recepcion) {
        $filas->prepend(['Recepción', $recepcion, Area::SECRETARIA]);
    }
    $informe = $expediente->informado_at;
@endphp
<x-tramite.tarjeta titulo="Revisiones" subtitulo="Una tras otra, en el orden de la ruta" icono="clipboard-check" tono="tono-verde">
    @foreach ($filas as [$nombre, $revision, $codigo])
        <div class="py-3 border-bottom border-gray-200 border-bottom-dashed">
            <div class="d-flex flex-stack gap-2">
                <span class="fw-bold text-gray-800">{{ $nombre }}
                    <span class="d-block text-muted fs-7 fw-semibold">{{ $revision?->area->nombre ?? Area::query()->where('codigo', $codigo)->value('nombre') }}</span>
                </span>
                @if ($revision)
                    @php($estado = $revision->estado)
                    <span class="badge badge-light-{{ $estado->color() }} fw-bold d-inline-flex align-items-center gap-1">
                        <x-tramite.icon :name="$estado->icono()" />{{ Ruta::resultado($revision) }}
                    </span>
                @else
                    <span class="badge badge-light text-gray-700 fw-bold">Aún no empieza</span>
                @endif
            </div>
            @if ($revision?->evaluado_at && $revision->estado !== EstadoEvaluacion::Pendiente)
                <div class="text-muted fs-7 mt-1">{{ $revision->cargo }} · {{ $revision->evaluado_at->format('d/m/Y H:i') }}</div>
            @elseif ($revision?->veces_observado > 0)
                <div class="text-muted fs-7 mt-1">{{ $codigo === Area::CONTABILIDAD ? 'El estudiante avisó que pagó: vuelve a revisar' : 'Corregido por el estudiante: vuelve a revisar' }}</div>
            @endif
            @if ($revision && in_array($revision->estado, [EstadoEvaluacion::Observado, EstadoEvaluacion::ConDeuda], true))
                <div class="d-flex gap-2 bg-light-danger rounded p-3 mt-2 text-gray-800">
                    <x-tramite.icon name="info-circle" class="fs-4 text-danger mt-1" />
                    <span>
                        @if ($revision->estado === EstadoEvaluacion::ConDeuda)
                            <span class="fw-bold">Saldo pendiente: S/ {{ number_format((float) $revision->monto_deuda, 2) }}.</span>
                        @endif
                        <span class="tramite-saltos">{{ $revision->observacion }}</span>
                    </span>
                </div>
            @endif
        </div>
    @endforeach
    <div class="d-flex flex-stack gap-2 py-3">
        <span class="fw-bold text-gray-800">Informe para Dirección
            <span class="d-block text-muted fs-7 fw-semibold">Coordinación Académica</span>
        </span>
        @if ($informe)
            <span class="badge badge-light-success fw-bold d-inline-flex align-items-center gap-1"><x-tramite.icon name="check-circle" />Hecho</span>
        @else
            <span class="badge badge-light text-gray-700 fw-bold">Aún no empieza</span>
        @endif
    </div>
    @if ($informe)
        <div class="text-muted fs-7">{{ $informe->format('d/m/Y H:i') }}</div>
    @endif
</x-tramite.tarjeta>
