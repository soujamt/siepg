{{--
    Resumen arriba del detalle del expediente: la constancia con su estado, quién lo tiene, cuánto lleva
    y el avance por etapas. Para el personal también el estudiante y los días en el paso actual, en color si se demora.
    Uso: <x-tramite.expediente.cabecera :expediente="$expediente" :personal="true" />
--}}
@props(['expediente', 'personal' => false])
@php
    use App\Enums\Tramite\EstadoExpediente;
    use App\Services\Tramite\Texto;
    $estado = $expediente->estado;
    $espera = $expediente->espera();
    $enManosDe = $expediente->enManosDe();
    $enDias = fn (int $dias) => match ($dias) { 0 => 'Menos de un día', 1 => '1 día hábil', default => "{$dias} días hábiles" };
    $datos = ['Registrado' => $expediente->created_at->format('d/m/Y H:i')];

    if ($espera) {
        // El estudiante ya ve qué corregir en su tarjeta: "En manos de" solo cuando lo tiene Posgrado
        if ($personal || $estado !== EstadoExpediente::Observado) {
            $datos['En manos de'] = $enManosDe;
        }
        if (! $personal) {
            $datos['En trámite'] = $enDias((int) $expediente->created_at->copy()->startOfDay()->diffInWeekdays(now()->startOfDay()));
        }
    } else {
        $datos[$estado === EstadoExpediente::Entregado ? 'Entregada' : 'Anulado'] = ($expediente->entregado_at ?? $expediente->anulado_at)?->format('d/m/Y H:i');
        $datos['Duración'] = $enDias($expediente->duracion());
    }
@endphp
<div class="card card-flush mb-5">
    <div class="card-body py-7">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <h2 class="fs-3 fw-bold text-gray-900 mb-0">{{ $expediente->tipo->nombre }}</h2>
            <x-tramite.estado :estado="$estado" />
        </div>
        @if ($personal)
            <div class="fs-6 fw-semibold text-gray-700 mt-1">
                {{ Texto::titulo($expediente->persona->nombre_completo) }}
                <span class="text-gray-500">· {{ $expediente->persona->numero_documento }} · {{ $expediente->nombrePrograma() }}</span>
            </div>
        @endif

        <div class="d-flex flex-wrap gap-3 mt-5">
            @foreach ($datos as $etiqueta => $valor)
                <div class="border border-gray-300 border-dashed rounded py-2 px-4 min-w-125px">
                    <div class="fs-8 fw-semibold text-gray-500 text-uppercase">{{ $etiqueta }}</div>
                    <div class="fs-6 fw-bold text-gray-800">{{ $valor }}</div>
                </div>
            @endforeach
            @if ($personal && $espera)
                <div class="border border-gray-300 border-dashed rounded py-2 px-4 min-w-125px">
                    <div class="fs-8 fw-semibold text-gray-500 text-uppercase">En este paso</div>
                    <div class="fs-6 fw-bold"><x-tramite.espera :espera="$espera" /></div>
                </div>
            @endif
        </div>

        <div class="separator separator-dashed my-6"></div>
        <x-tramite.expediente.pasos :expediente="$expediente" />
    </div>
</div>
