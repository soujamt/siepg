{{--
    Un informe generado, en una fila con su número, quién y cuándo, y el enlace al PDF.
    Uso: <x-tramite.expediente.informe :informe="$informe" />
--}}
@props(['informe'])
<div {{ $attributes->merge(['class' => 'tramite-documento d-flex align-items-center gap-4 p-4 rounded border border-gray-300 border-dashed '.$informe->clase->tono()]) }}>
    <span class="tramite-simbolo tramite-simbolo-sm"><x-tramite.icon :name="$informe->clase->icono()" /></span>
    <div class="flex-grow-1 min-w-0">
        <div class="fw-bold text-gray-900">{{ $informe->clase->etiqueta() }}
            <span class="text-gray-700 fw-semibold">· Nº {{ $informe->numero }}</span></div>
        <div class="tramite-sub fs-7">
            {{ $informe->area?->nombre }} · {{ $informe->fecha->format('d/m/Y') }} ·
            {{ $informe->con_firma ? 'con la firma de' : 'para firmar a mano por' }} {{ $informe->firmante_nombre }}
        </div>
    </div>
    @can('view', $informe)
        <a href="{{ route('tramite.personal.informe.pdf', $informe) }}" target="_blank" rel="noopener"
            class="btn btn-sm btn-light btn-active-light-primary flex-none d-inline-flex align-items-center gap-2"
            title="Abre el PDF del informe">
            <x-tramite.icon name="eye" />Ver
        </a>
    @endcan
</div>
