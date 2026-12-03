{{--
    Badge de un estado del expediente o de una evaluación (EstadoExpediente, EstadoEvaluacion), con su ícono:
    el color nunca va solo. Uso: <x-tramite.estado :estado="$expediente->estado" />
--}}
@props(['estado'])
<span {{ $attributes->merge(['class' => 'badge badge-light-' . $estado->color() . ' fw-bold d-inline-flex align-items-center gap-1 text-nowrap']) }}>
    <x-tramite.icon :name="$estado->icono()" class="tramite-badge-icono" />{{ $estado->etiqueta() }}
</span>
