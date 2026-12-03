{{-- Badge de un estado del expediente o de una evaluación (EstadoExpediente, EstadoEvaluacion). Uso: <x-tramite.estado :estado="$expediente->estado" /> --}}
@props(['estado'])
<span {{ $attributes->merge(['class' => 'badge badge-light-' . $estado->color() . ' fw-bold']) }}>{{ $estado->etiqueta() }}</span>
