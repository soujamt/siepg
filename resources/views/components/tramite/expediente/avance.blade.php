{{--
    Avance en 7 tramos, uno por etapa de la ruta (App\Services\Tramite\Ruta::ETAPAS), y debajo la etapa en texto:
    verde las hechas, azul la actual, roja si está observada o con deuda, gris si se anuló.
    Uso: <x-tramite.expediente.avance :expediente="$expediente" />  (para un anulado conviene evaluaciones.area)
--}}
@props(['expediente'])
@php
    use App\Enums\Tramite\EstadoExpediente;
    use App\Services\Tramite\Ruta;
    $estado = $expediente->estado;
    $actual = Ruta::etapa($expediente);
    $total = count(Ruta::ETAPAS);
    $clase = match ($estado) {
        EstadoExpediente::Observado, EstadoExpediente::ConDeuda => 'observada',
        EstadoExpediente::Anulado => 'anulada',
        default => 'actual',
    };
    $texto = match (true) {
        $estado === EstadoExpediente::Entregado => 'Finalizado',
        $estado === EstadoExpediente::Anulado => 'Anulado en la etapa ' . ($actual + 1) . ' de ' . $total . ' · ' . Ruta::ETAPAS[min($actual, $total - 1)][0],
        default => 'Etapa ' . ($actual + 1) . ' de ' . $total . ' · ' . Ruta::ETAPAS[$actual][0],
    };
@endphp
<div {{ $attributes }}>
    <div class="tramite-avance" aria-hidden="true">
        @foreach (Ruta::ETAPAS as $i => $etapa)
            <span class="{{ $i < $actual ? 'hecho' : ($i === $actual ? $clase : '') }}"></span>
        @endforeach
    </div>
    <div class="fs-7 fw-semibold tramite-sub mt-2">{{ $texto }}</div>
</div>
