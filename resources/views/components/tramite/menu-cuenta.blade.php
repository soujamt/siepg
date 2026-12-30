{{--
    El número de una opción del menú lateral. Lo que espera a quien mira va en su píldora; lo que espera al estudiante
    (tuya=false), solo el número. El reloj ámbar es el mismo de las tablas: alguno ya lleva Espera::ALERTA días hábiles o más.
    tramite.js lo vuelve a dibujar cuando cambian los pendientes sin recargar la página.
--}}
@props(['cantidad' => 0, 'tuya' => true, 'tarde' => false])
@if ($cantidad > 0)
    @php($cuando = 'Alguno espera hace ' . \App\Services\Tramite\Espera::ALERTA . ' días hábiles o más')
    <span class="menu-badge">
        @if ($tarde)
            <span class="tramite-sb-tarde" title="{{ $cuando }}"><x-tramite.icon name="clock" /><span class="visually-hidden">{{ $cuando }}. </span></span>
        @endif
        <span @class(['tramite-contador', 'ajeno' => ! $tuya])
            title="{{ $cantidad }} {{ $cantidad === 1 ? 'espera' : 'esperan' }} {{ $tuya ? 'tu atención' : 'al estudiante' }}">{{ $cantidad }}</span>
    </span>
@endif
