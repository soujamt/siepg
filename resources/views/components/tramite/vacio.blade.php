{{--
    Lo que dice una lista sin filas: qué no hay y qué llegará ahí.
    Uso: <x-tramite.vacio titulo="No hay solicitudes nuevas" texto="Cuando un estudiante envíe la suya, aparecerá aquí." />
    icono: por defecto, el check (no queda nada por hacer); false, ninguno (un null toma el de por defecto) · alDia: lo dice la figura (x-tramite.ilustracion)
    El contenido son los botones, si los lleva.
--}}
@props(['titulo', 'texto' => null, 'icono' => 'circle-check', 'alDia' => false])
<div {{ $attributes->class(['tramite-nada', 'al-dia' => $alDia]) }}>
    @if ($icono && ! $alDia)
        <x-tramite.icon :name="$icono" />
    @endif
    <p class="titulo">{{ $titulo }}</p>
    @if (filled($texto))
        <p>{{ $texto }}</p>
    @endif
    @if ($alDia)
        <x-tramite.ilustracion clave="aldia" />
    @endif
    {{ $slot }}
</div>
