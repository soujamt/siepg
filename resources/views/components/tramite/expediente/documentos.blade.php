{{--
    Los documentos del expediente: lo que adjuntó el estudiante, con sus versiones anteriores tachadas, y, para el personal, lo
    que generó la Escuela (los informes y la constancia), a medida que se genera.
    Uso: <x-tramite.expediente.documentos :expediente="$expediente" />  ·  estudiante: solo los suyos
    Usa documentos.requisito, tipo.requisitos, informes.area y constancia. Cada enlace lo abre su política de acceso.
--}}
@props(['expediente', 'estudiante' => false])
@php
    $ruta = $estudiante ? 'tramite.estudiante.documento' : 'tramite.personal.documento';
    // En el orden en que la constancia pide sus requisitos
    $orden = $expediente->tipo->requisitos->pluck('id_tramite_requisito')->flip();
    $porRequisito = $expediente->documentos->sortByDesc('version')->groupBy('id_tramite_requisito')
        ->sortBy(fn ($versiones, $idRequisito) => $orden[$idRequisito] ?? PHP_INT_MAX);
    $constancia = $estudiante ? null : $expediente->constancia;
    $informes = $estudiante ? collect() : $expediente->informes;
    $generados = $constancia || $informes->isNotEmpty();
@endphp
<x-tramite.tarjeta :titulo="$estudiante ? 'Tus documentos' : 'Documentos'" {{ $attributes }}>
    @if ($generados)
        <h3 class="tramite-subtitulo-seccion">De la Escuela</h3>
        @foreach ($informes as $informe)
            <x-tramite.documento :nombre="$informe->clase->titulo()" icono="file-text" wire:key="informe-{{ $informe->id_tramite_informe }}"
                :href="Gate::allows('view', $informe) ? route('tramite.personal.informe.pdf', $informe) : null">
                <span class="text-nowrap">N°&nbsp;{{ $informe->numero }}</span> · {{ $informe->area?->nombre }} · <x-tramite.fecha :de="$informe->fecha" :hora="false" />
            </x-tramite.documento>
        @endforeach
        @if ($constancia)
            <x-tramite.documento :nombre="$expediente->tipo->nombre . ' N° ' . $constancia->numero" icono="file-certificate" wire:key="constancia-{{ $constancia->getKey() }}"
                :href="Gate::allows('imprimir', $constancia) ? route('tramite.personal.constancia.pdf', $constancia) : null">
                Secretaría Académica · <x-tramite.fecha :de="$expediente->emitido_at" :hora="false" />
            </x-tramite.documento>
        @endif
        <h3 class="tramite-subtitulo-seccion mt-6">De {{ $expediente->nombreCorto() }}</h3>
    @endif
    @foreach ($porRequisito as $versiones)
        @php($vigente = $versiones->firstWhere('vigente', true) ?? $versiones->first())
        <x-tramite.documento :nombre="$vigente->requisito->nombre" :href="route($ruta, $vigente)" wire:key="documento-{{ $vigente->id_tramite_documento }}">
            PDF · {{ $vigente->tamano_legible }}@if ($vigente->version > 1) · corregid{{ \App\Services\Tramite\Texto::terminacion([$vigente->requisito->nombre]) }} el <x-tramite.fecha :de="$vigente->created_at" :hora="false" />@endif
        </x-tramite.documento>
        @foreach ($versiones->where('id_tramite_documento', '!=', $vigente->id_tramite_documento) as $anterior)
            {{-- La reemplazó la versión siguiente --}}
            @php($reemplazo = $versiones->where('version', '>', $anterior->version)->sortBy('version')->first())
            <x-tramite.documento :nombre="$anterior->requisito->nombre . ' anterior'" :href="route($ruta, $anterior)" reemplazado wire:key="documento-{{ $anterior->id_tramite_documento }}">
                {{ $estudiante ? 'Lo reemplazaste' : 'Lo reemplazó' }} el <x-tramite.fecha :de="$reemplazo?->created_at" :hora="false" />
            </x-tramite.documento>
        @endforeach
    @endforeach
</x-tramite.tarjeta>
