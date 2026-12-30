{{-- Lo último que pasó, en el inicio del personal (App\Services\Tramite\Inicio). Uso: <x-tramite.actividad :movimientos="$actividad" /> --}}
@props(['movimientos'])
<x-tramite.tarjeta titulo="Actividad reciente" cuerpo="pt-4">
    @if ($movimientos === [])
        <x-tramite.vacio :icono="false" titulo="Todavía no pasó nada" texto="Cuando un estudiante pida su constancia, aparecerá aquí." />
    @else
        <ol class="tramite-linea">
            @foreach ($movimientos as $movimiento)
                <li @class(['reciente' => $loop->first])><span class="punto"></span><x-tramite.fecha :de="$movimiento['cuando']" />
                    <p><b>{{ $movimiento['quien'] }}</b> {{ $movimiento['que'] }}</p>
                    <span class="persona"><a href="{{ $movimiento['url'] }}" class="text-nowrap text-reset text-hover-primary">{{ $movimiento['codigo'] }}</a></span></li>
            @endforeach
        </ol>
    @endif
</x-tramite.tarjeta>
