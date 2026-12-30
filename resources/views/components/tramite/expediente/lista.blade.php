{{--
    Todos los expedientes, con su estado y quién los tiene (Expedientes, en Consultas). En una pantalla más angosta, «Lo tiene» pasa
    debajo del estado y la constancia, debajo del nombre.
    Uso: <x-tramite.expediente.lista :expedientes="$expedientes" />
--}}
@props(['expedientes'])
@php($Estado = \App\Enums\Tramite\EstadoExpediente::class)
<div class="table-responsive">
    <table class="table align-middle table-row-dashed fs-6 gy-4 mb-0 tramite-tabla ancha" aria-label="Expedientes">
        <thead>
            <tr class="text-start gs-0">
                <th class="min-w-200px">Expediente</th>
                <th class="cede">Constancia</th>
                <th class="opcional">Pedida</th>
                <th>Estado</th>
                <th class="opcional">Lo tiene</th>
                <th>En espera</th>
                <th class="text-end"><span class="visually-hidden">Acción</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($expedientes as $expediente)
                @php($url = route('tramite.personal.expediente', [$expediente, 'desde' => 'expedientes']))
                @php($tiene = $expediente->quienLoTiene())
                <tr wire:key="expediente-{{ $expediente->id_tramite_expediente }}">
                    <x-tramite.expediente.quien :expediente="$expediente" :href="$url"><span class="con-dni">{{ $expediente->tipo->corto }} · </span><span class="cifra text-nowrap">{{ \App\Services\Tramite\Identidad::de($expediente->persona) }}</span></x-tramite.expediente.quien>
                    <td data-label="Constancia" class="text-gray-800 cede">{{ $expediente->tipo->corto }}</td>
                    <td data-label="Pedida" class="cifra text-gray-800 opcional"><x-tramite.fecha :de="$expediente->created_at" :hora="false" /></td>
                    <td data-label="Estado"><div><x-tramite.estado :estado="$expediente->estado" />
                        @if ($tiene)
                            <div class="debajo">{{ $tiene === 'Estudiante' ? 'Espera al estudiante' : "En {$tiene}" }}</div>
                        @endif
                    </div></td>
                    <td data-label="Lo tiene" class="text-gray-800 opcional">@if ($tiene){{ $tiene }}@else<span class="text-muted">Nadie</span>@endif</td>
                    <td data-label="En espera">
                        @if ($expediente->estado->esFinal())
                            <span class="text-gray-800 cifra">{{ $expediente->estado === $Estado::Anulado ? 'Se anuló' : 'Se entregó' }} el <span class="text-nowrap">{{ ($expediente->entregado_at ?? $expediente->anulado_at)?->format('d/m/Y') }}</span></span>
                        @else
                            <span class="text-nowrap"><x-tramite.espera :espera="$expediente->espera()" /></span>
                        @endif
                    </td>
                    <td class="accion text-end"><x-tramite.enlace :href="$url" icono="eye" tamano="sm" aria-label="Ver {{ $expediente->codigo }}, de {{ $expediente->nombreEstudiante() }}">Ver</x-tramite.enlace></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
