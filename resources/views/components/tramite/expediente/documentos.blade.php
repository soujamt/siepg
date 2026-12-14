{{--
    PDF adjuntos del expediente: el vigente de cada requisito y, debajo, sus versiones reemplazadas.
    Uso: <x-tramite.expediente.documentos :expediente="$expediente" ruta="tramite.personal.documento" />
    (usa documentos.requisito y tipo.requisitos; la ruta abre el PDF con su política de acceso)
--}}
@props(['expediente', 'ruta', 'titulo' => 'Documentos', 'subtitulo' => 'Guardados en privado'])
@php
    // En el orden en que el tipo pide sus requisitos
    $orden = $expediente->tipo->requisitos->pluck('id_tramite_requisito')->flip();
    $porRequisito = $expediente->documentos->sortByDesc('version')->groupBy('id_tramite_requisito')
        ->sortBy(fn ($versiones, $idRequisito) => $orden[$idRequisito] ?? PHP_INT_MAX);
@endphp
<x-tramite.tarjeta :titulo="$titulo" :subtitulo="$subtitulo" icono="file-detail" tono="tono-rojo">
    <div class="d-flex flex-column gap-3">
        @foreach ($porRequisito as $versiones)
            @php($documento = $versiones->firstWhere('vigente', true) ?? $versiones->first())
            <div class="tramite-documento d-flex align-items-center gap-4 p-4 rounded border border-gray-300 border-dashed">
                <x-tramite.icon name="file-detail" class="fs-2x text-danger flex-none" />
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-bold text-gray-800">{{ $documento->requisito->nombre }}</div>
                    <div class="text-muted fs-7 text-truncate">
                        {{ $documento->nombre_original }} · {{ $documento->tamano_legible }}
                        @if ($documento->version > 1)
                            · versión {{ $documento->version }}
                        @endif
                    </div>
                    @foreach ($versiones->where('id_tramite_documento', '!=', $documento->id_tramite_documento) as $anterior)
                        <a href="{{ route($ruta, $anterior) }}" target="_blank" rel="noopener" class="d-inline-block text-muted text-hover-primary fs-8 me-3">
                            Versión {{ $anterior->version }} (reemplazada)
                        </a>
                    @endforeach
                </div>
                @if ($documento->version > 1)
                    <span class="badge badge-light-primary fw-bold">Corregido</span>
                @endif
                <a href="{{ route($ruta, $documento) }}" target="_blank" rel="noopener"
                    class="btn btn-sm btn-light btn-active-light-primary flex-none d-inline-flex align-items-center gap-2">
                    <x-tramite.icon name="eye" />Ver
                </a>
            </div>
        @endforeach
    </div>
</x-tramite.tarjeta>
