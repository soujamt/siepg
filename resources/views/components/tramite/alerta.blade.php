{{--
    Alerta del módulo: qué pasa, en una franja con su sello y, si hace falta, qué hacer.

    Uso:
      <x-tramite.alerta tono="turno" icono="inbox" titulo="Te toca recibirla" texto="Comprueba el pago y los documentos.">
          <x-slot name="botones">…</x-slot>
      </x-tramite.alerta>

    tono     exito (algo salió bien) · peligro (hay algo por resolver) · turno (le toca a quien mira, en el color de su rol) ·
             neutro (en curso: no hay que hacer nada) · cerrado (se anuló: ya no sigue)
    icono    el de turno y neutro; los otros tres llevan su signo. Con icono="ban", el signo de anular
    etiqueta div, section o form. Un formulario (observar, hacer un informe, entregar) es la misma franja con sus campos en
             «cuerpo» y [Cancelar] [Acción] en «pie»
    reciente true: acaba de pasar, y el check se traza
    Contenido: cuerpo (lo que hace falta para decidir, sobre blanco), acciones (los botones: junto al texto o, si hay cuerpo, en el
    pie) y queda (lo que se dice a la izquierda del pie). Con botones en los dos sitios: botones (junto al texto) y pie.
--}}
@props(['tono' => 'neutro', 'icono' => null, 'titulo', 'texto' => null, 'etiqueta' => 'div', 'reciente' => false, 'nivel' => 'h2'])
@php
    $signo = $icono === 'ban' ? 'cerrado' : (in_array($tono, ['exito', 'peligro', 'cerrado'], true) ? $tono : null);
    if (isset($acciones)) {
        isset($cuerpo) ? $pie = $acciones : $botones = $acciones;
    }
@endphp
<{{ $etiqueta }} {{ $attributes->class(['tramite-alerta', $tono, 'recien' => $reciente])->merge($etiqueta === 'form' ? ['novalidate' => true] : []) }}>
    <div class="tramite-alerta-franja">
        <span class="tramite-alerta-icono" aria-hidden="true">
            @if ($signo)
                <x-tramite.signo :tipo="$signo" />
            @elseif ($icono)
                <x-tramite.icon :name="$icono" />
            @endif
        </span>
        <div class="tramite-alerta-mensaje">
            <{{ $nivel }} class="tramite-alerta-titulo">{{ $titulo }}</{{ $nivel }}>
            @if (filled($texto))
                <p class="tramite-alerta-texto">{{ $texto }}</p>
            @endif
        </div>
        @isset($botones)
            <div class="tramite-alerta-acciones">{{ $botones }}</div>
        @endisset
    </div>
    @isset($cuerpo)
        <div {{ $cuerpo->attributes->class(['tramite-alerta-cuerpo']) }}>{{ $cuerpo }}</div>
    @endisset
    @isset($pie)
        <div class="tramite-alerta-pie">
            @isset($queda)
                <p class="tramite-alerta-queda">{{ $queda }}</p>
            @endisset
            <div class="tramite-alerta-acciones">{{ $pie }}</div>
        </div>
    @endisset
</{{ $etiqueta }}>
