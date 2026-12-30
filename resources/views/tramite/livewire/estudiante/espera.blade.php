{{--
    Un trámite que espera al estudiante, en Mis trámites. Si es el único, la alerta trae las palabras de la oficina; si hay varios, cada
    una va en una franja con su botón. Al corregir, el formulario se abre dentro de la misma alerta.
    Usa $expediente (con Expediente::DETALLE), $sola y $corrigiendo.
--}}
@php
    use App\Enums\Tramite\EstadoExpediente;
    use App\Services\Tramite\AhoraEstudiante;
    use App\Services\Tramite\Pedido;

    $ahora = AhoraEstudiante::enLaLista($expediente);
    $pedido = $expediente->estado === EstadoExpediente::Observado ? Pedido::de($expediente) : null;
    $abierto = $corrigiendo === $expediente->getKey();
    $conCita = ($sola || $abierto) && filled($pedido?->texto);
    $ver = route('tramite.estudiante.expediente', $expediente);
@endphp
<x-tramite.alerta :tono="$ahora->tono" :titulo="$ahora->titulo"
    :texto="$pedido && ! $sola && ! $abierto && ! $pedido->soloFisico() && filled($pedido->texto) ? Str::limit($pedido->texto, 180) : $ahora->texto"
    :class="$ahora->grande && ($sola || $abierto) ? 'grande' : ''" id="espera-{{ $expediente->getKey() }}" wire:key="espera-{{ $expediente->getKey() }}-{{ $abierto ? 'abierto' : 'cerrado' }}">
    @if ($conCita || $abierto)
        <x-slot name="cuerpo">
            @if ($conCita)
                <x-tramite.cita :quien="$pedido->oficina()" :cuando="$pedido->cuando()">{{ $pedido->texto }}</x-tramite.cita>
            @endif
            @if ($abierto)
                @include('tramite.livewire.estudiante.corregir')
            @endif
        </x-slot>
    @endif
    @unless ($abierto)
        <x-slot :name="$sola && $ahora->grande ? 'pie' : 'botones'">
            @if ($pedido && $pedido->fisico === [])
                @if ($sola)
                    <x-tramite.enlace :href="$ver" icono="eye">Ver el expediente</x-tramite.enlace>
                @endif
                <x-tramite.boton color="danger" icono="upload" wire:click="corregir({{ $expediente->getKey() }})">Corregir ahora</x-tramite.boton>
            @elseif ($pedido)
                <x-tramite.enlace :href="$ver" icono="arrow-right" color="danger">{{ $pedido->soloFisico() ? 'Ver qué traer' : 'Ver qué hacer' }}</x-tramite.enlace>
            @elseif ($expediente->estado === EstadoExpediente::ConDeuda)
                <x-tramite.enlace :href="$ver" icono="arrow-right" color="danger">Ver qué hacer</x-tramite.enlace>
            @else
                <x-tramite.enlace :href="$ver" icono="map-pin">Ver dónde</x-tramite.enlace>
            @endif
        </x-slot>
    @endunless
</x-tramite.alerta>
