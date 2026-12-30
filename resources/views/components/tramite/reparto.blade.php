{{--
    Un paso de la ruta en el inicio del personal, con cuántos expedientes hay en él. Va dentro de <ol class="tramite-pasos reparto">.
    clase: tuyo, otro, hay o vacio · marca: el número; o icono, si ahí no va un número · lo que va debajo de la oficina es el contenido
--}}
@props(['clase', 'titulo', 'oficina', 'marca' => null, 'icono' => null])
<li class="{{ $clase }}"><div class="tramite-paso-marca">@if ($icono)<x-tramite.icon :name="$icono" />@else{{ $marca }}@endif</div>
    <div class="tramite-paso-texto"><div class="tramite-paso-titulo">{{ $titulo }}</div><div class="tramite-paso-quien">{{ $oficina }}</div>{{ $slot }}</div></li>
