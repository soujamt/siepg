{{--
    Cabecera del detalle del expediente: la constancia con su color y su estado, los datos principales en recuadros
    y la ruta de 7 etapas. Para el personal también el estudiante, quién lo tiene y los días en el paso actual,
    en color si se demora.
    Uso: <x-tramite.expediente.cabecera :expediente="$expediente" :personal="true" />
--}}
@props(['expediente', 'personal' => false])
@php
    use App\Enums\Tramite\EstadoExpediente;
    use App\Services\Tramite\Texto;
    $estado = $expediente->estado;
    $tipo = $expediente->tipo;
    $espera = $expediente->espera();
    $enDias = fn (int $dias) => match ($dias) { 0 => 'Menos de un día', 1 => '1 día hábil', default => "{$dias} días hábiles" };
    $datos = ['Expediente' => $expediente->codigo, 'Registrado' => $expediente->created_at->format('d/m/Y H:i')];

    if ($espera) {
        // El estudiante ya ve qué corregir o pagar en "Ahora": "Lo tiene" solo cuando lo tiene Posgrado
        if ($personal || ! $estado->esperaAlEstudiante()) {
            $datos['Lo tiene'] = $expediente->loTiene();
        }
        if (! $personal) {
            $datos['En trámite'] = $enDias((int) $expediente->created_at->copy()->startOfDay()->diffInWeekdays(now()->startOfDay()));
        }
    } else {
        $datos[$estado === EstadoExpediente::Entregado ? 'Entregada' : 'Anulado'] = ($expediente->entregado_at ?? $expediente->anulado_at)?->format('d/m/Y H:i');
        $datos['Duración'] = $enDias($expediente->duracion());
    }
@endphp
<div class="card card-flush mb-5 tramite-ficha {{ $tipo->tono }}">
    <div class="card-body p-6 p-lg-8">
        <div class="d-flex flex-wrap align-items-center gap-4">
            <span class="tramite-simbolo tramite-simbolo-xl"><x-tramite.icon :name="$tipo->simbolo" /></span>
            <div class="flex-grow-1 min-w-0">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <h2 class="fs-2 fw-bold text-gray-900 mb-0">{{ $tipo->nombre }}</h2>
                    <x-tramite.estado :estado="$estado" class="fs-6" />
                </div>
                <div class="fs-6 fw-semibold text-gray-800 mt-1">
                    @if ($personal)
                        {{ Texto::titulo($expediente->persona->nombre_completo) }}
                        <span class="tramite-sub">· {{ $expediente->persona->numero_documento }} · {{ $expediente->nombrePrograma() }}</span>
                    @else
                        <span class="tramite-sub">{{ $expediente->nombrePrograma() }}</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-3 mt-6">
            @foreach ($datos as $etiqueta => $valor)
                <div class="tramite-dato">
                    <div class="tramite-dato-titulo">{{ $etiqueta }}</div>
                    <div class="tramite-dato-valor">{{ $valor }}</div>
                </div>
            @endforeach
            @if ($personal && $espera)
                <div class="tramite-dato">
                    <div class="tramite-dato-titulo">En este paso</div>
                    <div class="tramite-dato-valor"><x-tramite.espera :espera="$espera" /></div>
                </div>
            @endif
        </div>

        <div class="separator separator-dashed my-7"></div>
        <x-tramite.expediente.pasos :expediente="$expediente" />
    </div>
</div>
