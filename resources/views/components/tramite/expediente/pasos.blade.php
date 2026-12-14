{{--
    Ruta del expediente: las 7 etapas (App\Services\Tramite\Ruta::ETAPAS), con quién la hace y cómo va.
    Hecha: check verde con su fecha; en curso: azul con lo que espera ("Por recibir", "En firma"...); observada o con
    deuda: roja; anulada: gris. El color nunca va solo: cada etapa dice su situación en texto.
    Va dentro de <x-tramite.expediente.cabecera>. Usa evaluaciones.area.
--}}
@props(['expediente'])
@php
    use App\Enums\Tramite\EstadoEvaluacion;
    use App\Enums\Tramite\EstadoExpediente;
    use App\Models\Tramite\Area;
    use App\Services\Tramite\Ruta;

    $aprobada = fn (string $codigo) => ($r = $expediente->revisionDe($codigo)) && $r->estado === EstadoEvaluacion::Conforme ? $r->evaluado_at : null;
    $fechas = [
        $expediente->created_at,
        $expediente->recibido_at,
        $aprobada(Area::COORDINACION),
        $aprobada(Area::CONTABILIDAD),
        $expediente->informado_at,
        $expediente->firmado_at,
        $expediente->entregado_at,
    ];
    $estado = $expediente->estado;
    $actual = Ruta::etapa($expediente);
    [$clase, $detalle] = match ($estado) {
        EstadoExpediente::Observado => ['observada', 'Observada'],
        EstadoExpediente::ConDeuda => ['observada', 'Con deuda'],
        EstadoExpediente::Anulado => ['anulada', 'Anulado'],
        EstadoExpediente::Registrado => ['actual', 'Por recibir'],
        EstadoExpediente::PorEmitir => ['actual', 'Por generar'],
        EstadoExpediente::Emitido => ['actual', 'En firma'],
        EstadoExpediente::Listo => ['actual', 'Por recoger'],
        default => ['actual', 'En curso'],
    };
@endphp
<ol class="tramite-ruta" aria-label="Ruta del trámite">
    @foreach (Ruta::ETAPAS as $i => [$nombre, $quien, $icono])
        @php($hecha = $i < $actual)
        @php($esActual = $i === $actual)
        <li class="{{ $hecha ? 'hecho' : ($esActual ? $clase : '') }}" @if ($esActual) aria-current="step" @endif>
            <span class="tramite-ruta-icono">
                <x-tramite.icon :name="match (true) { $hecha => 'check', $esActual && $clase === 'observada' => 'x', $esActual && $clase === 'anulada' => 'minus', default => $icono }" />
            </span>
            <span class="tramite-ruta-texto">
                <span class="tramite-ruta-nombre">{{ $nombre }}</span>
                <span class="tramite-ruta-quien">{{ $quien }}</span>
                <span class="tramite-ruta-detalle">
                    @if ($hecha)
                        {{ $fechas[$i]?->format('d/m') ?? 'Hecho' }}
                    @elseif ($esActual)
                        {{ $detalle }}
                    @else
                        {{ $estado === EstadoExpediente::Anulado ? '—' : 'Pendiente' }}
                    @endif
                </span>
            </span>
        </li>
    @endforeach
</ol>
