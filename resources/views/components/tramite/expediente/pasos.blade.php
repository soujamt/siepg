{{-- Avance del expediente por etapas, con la fecha de cada una. Uso: <x-tramite.expediente.pasos :expediente="$expediente" /> --}}
@props(['expediente'])
@php
    $pasos = [
        'Registrado' => $expediente->created_at,
        'Recibido' => $expediente->recibido_at,
        'Evaluado' => $expediente->conforme_at,
        'Emitida' => $expediente->emitido_at,
        'Firmada' => $expediente->firmado_at,
        'Entregada' => $expediente->entregado_at,
    ];
    $actual = array_search(null, array_values($pasos), true);
    $problema = match ($expediente->estado) {
        \App\Enums\Tramite\EstadoExpediente::Observado => 'Observado',
        \App\Enums\Tramite\EstadoExpediente::Anulado => 'Anulado',
        default => null,
    };
@endphp
<div class="card card-flush mb-5">
    <div class="card-body py-6">
        <div class="tramite-pasos">
            @foreach ($pasos as $nombre => $fecha)
                @php($esActual = $loop->index === $actual)
                @php($mal = $esActual && $problema)
                @unless ($loop->first)
                    <div class="tramite-paso-linea {{ $fecha ? 'completa' : '' }}"></div>
                @endunless
                <div class="tramite-paso">
                    @if ($fecha)
                        <x-tramite.icon name="check-circle" class="fs-2tx text-success" />
                    @elseif ($mal)
                        <x-tramite.icon name="x-circle" class="fs-2tx text-danger" />
                    @else
                        <x-tramite.icon name="hourglass" class="fs-2tx {{ $esActual ? 'text-primary' : 'text-gray-300' }}" />
                    @endif
                    <div class="fs-7 fw-bold mt-1 {{ $mal ? 'text-danger' : ($fecha || $esActual ? 'text-gray-800' : 'text-gray-500') }}">
                        {{ $mal ? $problema : $nombre }}</div>
                    <div class="fs-8 fw-semibold text-gray-500">
                        {{ $fecha ? $fecha->format('d/m/Y') : ($esActual && ! $problema ? 'En curso' : ($mal ? '' : 'Pendiente')) }}
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
