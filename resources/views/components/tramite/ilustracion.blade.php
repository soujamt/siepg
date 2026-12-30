{{--
    Una de las dos figuras del módulo, con su versión para el modo oscuro: «estudiante» (la bienvenida de quien entra por
    primera vez) y «aldia» (una oficina sin nada pendiente). Solo donde no hay trabajo por hacer.
    Acompaña a un texto que ya lo dice todo: el lector de pantalla la salta.

    Las imágenes son de la licencia de Metronic y no van en el repositorio, que es público: se copian a mano a
    public/assets-tramite/media/ilustra (App\Services\Tramite\Ilustracion). Sin ellas, la pantalla queda igual, sin figura.
    Uso: <x-tramite.ilustracion clave="aldia" />
--}}
@props(['clave'])
@php($figura = \App\Services\Tramite\Ilustracion::de($clave))
@if ($figura)
    @foreach (['claro' => 'theme-light-show', 'oscuro' => 'theme-dark-show'] as $tema => $ver)
        <img src="{{ $figura->url($tema) }}" width="{{ $figura->ancho }}" height="{{ $figura->alto }}" alt=""
            {{ $attributes->class(['tramite-ilustra', $ver]) }} />
    @endforeach
@endif
