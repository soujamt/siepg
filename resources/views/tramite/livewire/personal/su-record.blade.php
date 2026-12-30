{{--
    El récord de esta solicitud, y el DNI si lo adjuntó, al lado de los datos que se comparan o se corrigen.
    Usa $cuentaNueva y $encabezado. Si la constancia no pide el récord, los datos se comparan con los registros de la Escuela.
--}}
@php($documentos = collect(['record', 'dni'])->map(fn ($requisito) => $cuentaNueva->adjunto($requisito))->filter())
<h3 class="tramite-alerta-sub">{{ $cuentaNueva->adjunto('record') ? $encabezado : 'Compáralo con los registros de la Escuela' }}</h3>
@foreach ($documentos as $documento)
    <x-tramite.documento :nombre="$documento->requisito->nombre" :href="route('tramite.personal.documento', $documento)" wire:key="comparar-{{ $documento->id_tramite_documento }}">
        PDF · {{ $documento->tamano_legible }}@if ($documento->version > 1) · corregid{{ \App\Services\Tramite\Texto::terminacion([$documento->requisito->nombre]) }} el <x-tramite.fecha :de="$documento->created_at" :hora="false" />@endif
    </x-tramite.documento>
@endforeach
