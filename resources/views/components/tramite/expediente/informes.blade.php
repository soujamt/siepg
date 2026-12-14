{{--
    Documentos que genera el sistema en la ruta del expediente, para el personal: los informes de Contabilidad y de
    Coordinación y la constancia, a medida que se generan. Antes, un texto dice que aparecerán aquí.
    Uso: <x-tramite.expediente.informes :expediente="$expediente" />  (usa informes y constancia)
--}}
@props(['expediente'])
@php
    $constancia = $expediente->constancia;
    $situacion = match (true) {
        $expediente->entregado_at !== null => 'entregada el ' . $expediente->entregado_at->format('d/m/Y') . ' a ' . $expediente->entregado_a,
        $expediente->firmado_at !== null => 'firmada el ' . $expediente->firmado_at->format('d/m/Y'),
        default => 'en firma del director',
    };
@endphp
<x-tramite.tarjeta titulo="Documentos del trámite" subtitulo="Los genera el sistema con los datos del expediente" icono="folder-open" tono="tono-morado">
    @if ($expediente->informes->isEmpty() && ! $constancia)
        <div class="d-flex align-items-center gap-3 tramite-sub fs-6">
            <x-tramite.icon name="file" class="fs-2x text-gray-500" />
            <span>Aquí aparecerán los informes de Contabilidad y Coordinación y la constancia, a medida que se generen.</span>
        </div>
    @else
        <div class="d-flex flex-column gap-3">
            @foreach ($expediente->informes as $informe)
                <x-tramite.expediente.informe :informe="$informe" wire:key="informe-{{ $informe->id_tramite_informe }}" />
            @endforeach
            @if ($constancia)
                <div class="tramite-documento d-flex align-items-center gap-4 p-4 rounded border border-gray-300 border-dashed {{ $expediente->tipo->tono }}"
                    wire:key="constancia-{{ $constancia->getKey() }}">
                    <span class="tramite-simbolo tramite-simbolo-sm"><x-tramite.icon name="certification" /></span>
                    <div class="flex-grow-1 min-w-0">
                        <div class="fw-bold text-gray-900">{{ $expediente->tipo->nombre }}
                            <span class="text-gray-700 fw-semibold">· N° {{ $constancia->numero }}</span></div>
                        <div class="tramite-sub fs-7">Secretaría Académica · generada el {{ $expediente->emitido_at?->format('d/m/Y') }} · {{ $situacion }}</div>
                    </div>
                    @can('imprimir', $constancia)
                        <a href="{{ route('tramite.personal.constancia.pdf', $constancia) }}" target="_blank" rel="noopener"
                            class="btn btn-sm btn-light btn-active-light-primary flex-none d-inline-flex align-items-center gap-2"
                            title="Abre el PDF de la constancia">
                            <x-tramite.icon name="eye" />Ver
                        </a>
                    @endcan
                </div>
            @endif
        </div>
    @endif
</x-tramite.tarjeta>
