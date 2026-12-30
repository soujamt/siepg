{{--
    Lo que se le pidió al estudiante y, al lado, lo que respondió, para compararlo sin salir del paso.
    Usa $expediente y $pedido (App\Services\Tramite\Pedido).
--}}
@php
    $respuesta = $pedido->respuesta();
    $enviados = $pedido->enviados();
    $entregados = $pedido->entregados();
    $escribio = $pedido->comentario();
@endphp
<dl class="tramite-respuesta">
    <div>
        <dt>Pediste · <x-tramite.fecha :de="$pedido->cuando()" /></dt>
        <dd>{{ $pedido->texto }}@if ($pedido->fisico)
                <ul class="tramite-lista {{ filled($pedido->texto) ? 'mt-4' : '' }}">
                    @foreach ($pedido->fisico as $documento)
                        <li><x-tramite.icon name="file-text" /><span>{{ $documento }}</span></li>
                    @endforeach
                </ul>
            @endif</dd>
    </div>
    <div>
        <dt>{{ $enviados->isNotEmpty() ? 'Envió' : ($entregados ? 'Avisó' : 'Respondió') }} · <x-tramite.fecha :de="$respuesta?->created_at" /></dt>
        <dd>{{ $escribio }}@if ($entregados)
                <ul class="tramite-lista {{ filled($escribio) ? 'mt-4' : '' }}">
                    @foreach ($entregados as $documento)
                        <li><x-tramite.icon name="check" /><span>{{ $documento }}</span></li>
                    @endforeach
                </ul>
            @elseif (blank($escribio) && $enviados->isEmpty())
                {{ $respuesta?->descripcion }}
            @endif</dd>
        @foreach ($enviados as $documento)
            <x-tramite.documento :nombre="$documento->requisito->nombre . ' corregid' . \App\Services\Tramite\Texto::terminacion([$documento->requisito->nombre])"
                :href="route('tramite.personal.documento', $documento)">PDF · {{ $documento->tamano_legible }}</x-tramite.documento>
        @endforeach
    </div>
</dl>
