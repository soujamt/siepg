{{--
    Fila de expediente de las tablas del inicio y las bandejas: número y estudiante, constancia con su color,
    estado y quién lo tiene, cuánto lleva en su paso (o cuándo terminó) y el botón con el paso que toca.
    Uso: <x-tramite.expediente.fila :expediente="$expediente" desde="recepcion" />  (usa tipo y persona; la espera, conEspera)
--}}
@props(['expediente', 'desde'])
@php($final = $expediente->estado->esFinal())
<tr {{ $attributes }}>
    <td data-label="Expediente">
        <div class="d-flex flex-column">
            <span class="text-gray-900 fw-bold">{{ $expediente->codigo }}</span>
            <span class="text-gray-800 fs-7">{{ \App\Services\Tramite\Texto::titulo($expediente->persona->nombre_completo) }}</span>
            <span class="tramite-sub fs-8">{{ $expediente->persona->numero_documento }}</span>
        </div>
    </td>
    <td data-label="Constancia">
        <span class="tramite-chip {{ $expediente->tipo->tono }}"><x-tramite.icon :name="$expediente->tipo->simbolo" />{{ $expediente->tipo->corto }}</span>
    </td>
    <td data-label="Estado">
        <div class="d-flex flex-column align-items-start gap-1">
            <x-tramite.estado :estado="$expediente->estado" />
            @unless ($final)
                <span class="tramite-sub fs-7">{{ $expediente->loTiene() }}</span>
            @endunless
        </div>
    </td>
    <td data-label="{{ $final ? 'Cierre' : 'En espera' }}">
        @if ($final)
            <span class="tramite-sub fs-7">{{ ($expediente->entregado_at ?? $expediente->anulado_at)?->format('d/m/Y') }}</span>
        @else
            <x-tramite.espera :espera="$expediente->espera()" />
        @endif
    </td>
    <td class="acciones text-end">
        <x-tramite.expediente.accion :expediente="$expediente" :desde="$desde" />
    </td>
</tr>
