{{--
    Lo que abre la campanita: de dónde viene su número, con un enlace a cada cosa. No hay avisos «leídos»: una fila se va sola
    cuando se atiende. Va dentro de un menú desplegable de Metronic (layouts/base); tramite.js cambia su contenido cuando un
    paso de Livewire cambia los pendientes (App\Services\Tramite\Pendientes, que arma estos datos).

    filas: lista de ['icono', 'titulo', 'detalle', 'url', 'cantidad' (del personal), 'tono' («observado» u null)]
    total: el número de la campanita · cosa: «expediente» o «trámite» (el estudiante) · pie: ['texto', 'url'] o null
--}}
@props(['filas' => [], 'total' => 0, 'cosa' => 'expediente', 'pie' => null])
@php($estudiante = $cosa === 'trámite')
<div class="menu menu-sub menu-sub-dropdown tramite-avisos" data-kt-menu="true" role="dialog" aria-label="Avisos" data-avisos>
    @if ($total)
        <div class="tramite-avisos-cab">
            <h2 class="titulo">{{ $total === 1 ? "Te espera 1 {$cosa}" : "Te esperan {$total} {$cosa}s" }}</h2>
            {{-- Al estudiante le escribe el sistema (AvisarAlEstudiante); al personal, no --}}
            <p class="sub">{{ $estudiante ? 'También te lo dijimos por correo.' : 'Lo mismo que hay en tus bandejas.' }}</p>
        </div>
        <div class="tramite-avisos-lista">
            @foreach ($filas as $fila)
                <a href="{{ $fila['url'] }}" @class(['tramite-aviso-fila', $fila['tono'] ?? null])>
                    <x-tramite.icon :name="$fila['icono']" />
                    <span class="texto"><span class="titulo">{{ $fila['titulo'] }}</span><span class="detalle">{{ $fila['detalle'] }}</span></span>
                    @isset($fila['cantidad'])
                        <span class="cuenta cifra">{{ $fila['cantidad'] }}</span>
                    @endisset
                </a>
            @endforeach
        </div>
        @if ($pie)
            <div class="tramite-avisos-pie"><a href="{{ $pie['url'] }}">{{ $pie['texto'] }}</a></div>
        @endif
    @else
        <div class="tramite-avisos-vacio">
            <x-tramite.icon name="circle-check" />
            <p class="titulo">No tienes nada pendiente</p>
            <p>Cuando algo te espere, lo verás aquí{{ $estudiante ? ' y te llegará un correo' : '' }}.</p>
        </div>
    @endif
</div>
