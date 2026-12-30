{{--
    Los expedientes anulados: cuándo, qué oficina lo anuló y por qué. «Lo tiene» y «En espera» ya no dicen nada de ellos.
    Uso: <x-tramite.expediente.anulados :expedientes="$expedientes" />  (con movimientos.area, para saber quién)
--}}
@props(['expedientes'])
<div class="table-responsive">
    <table class="table align-middle table-row-dashed fs-6 gy-4 mb-0 tramite-tabla ancha" aria-label="Expedientes anulados">
        <thead>
            <tr class="text-start gs-0">
                <th class="min-w-200px">Expediente</th>
                <th class="cede">Constancia</th>
                <th>Se anuló</th>
                <th class="min-w-200px">Motivo</th>
                <th class="text-end"><span class="visually-hidden">Acción</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($expedientes as $expediente)
                @php($url = route('tramite.personal.expediente', [$expediente, 'desde' => 'expedientes']))
                <tr wire:key="anulado-{{ $expediente->id_tramite_expediente }}">
                    <x-tramite.expediente.quien :expediente="$expediente" :href="$url"><span class="con-dni">{{ $expediente->tipo->corto }} · </span><span class="cifra text-nowrap">{{ \App\Services\Tramite\Identidad::de($expediente->persona) }}</span></x-tramite.expediente.quien>
                    <td data-label="Constancia" class="text-gray-800 cede">{{ $expediente->tipo->corto }}</td>
                    <td data-label="Se anuló"><div><div class="text-gray-800 cifra"><x-tramite.fecha :de="$expediente->anulado_at" :hora="false" /></div>
                        <div class="text-muted fs-7">{{ $expediente->areaQueAnulo()?->oficina() }}</div></div></td>
                    <td data-label="Motivo" class="bloque"><div class="tramite-motivo">«{{ $expediente->motivo_anulacion }}»</div></td>
                    <td class="accion text-end"><x-tramite.enlace :href="$url" icono="eye" tamano="sm" aria-label="Ver {{ $expediente->codigo }}, de {{ $expediente->nombreEstudiante() }}">Ver</x-tramite.enlace></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
