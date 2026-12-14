{{--
    Avance del expediente por las etapas de la ruta (App\Services\Tramite\Ruta::ETAPAS), con la fecha de las terminadas.
    La etapa en curso se marca en rojo si espera al estudiante (observado o con deuda) o si se anuló ahí.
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
    $actual = Ruta::etapa($expediente);
    $problema = match ($expediente->estado) {
        EstadoExpediente::Observado => 'Observado',
        EstadoExpediente::ConDeuda => 'Con deuda',
        EstadoExpediente::Anulado => 'Anulado',
        default => null,
    };
@endphp
<div class="tramite-pasos">
    @foreach (Ruta::ETAPAS as $i => [$nombre, $quien, $icono])
        @php($hecha = $i < $actual)
        @php($esActual = $i === $actual)
        @php($mal = $esActual && $problema)
        @unless ($loop->first)
            <div class="tramite-paso-linea {{ $hecha ? 'completa' : '' }}"></div>
        @endunless
        <div class="tramite-paso">
            @if ($hecha)
                <x-tramite.icon name="check-circle" class="fs-2tx text-success" />
            @elseif ($mal)
                <x-tramite.icon name="x-circle" class="fs-2tx text-danger" />
            @else
                <x-tramite.icon :name="$icono" class="fs-2tx {{ $esActual ? 'text-primary' : 'text-gray-400' }}" />
            @endif
            <div class="fs-7 fw-bold mt-1 {{ $mal ? 'text-danger' : ($hecha || $esActual ? 'text-gray-800' : 'text-gray-600') }}">
                {{ $mal ? $problema : $nombre }}</div>
            <div class="fs-8 fw-semibold text-gray-600">
                @if ($hecha)
                    {{ $fechas[$i]?->format('d/m/Y') ?? 'Hecho' }}
                @elseif ($esActual && ! $problema)
                    En curso · {{ $quien }}
                @elseif ($mal)
                    {{ $expediente->estado === EstadoExpediente::Anulado ? '' : 'Estudiante' }}
                @else
                    {{ $quien }}
                @endif
            </div>
        </div>
    @endforeach
</div>
