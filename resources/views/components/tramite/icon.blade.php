{{--
    Ícono del módulo: Tabler Icons, de línea (el layout carga la fuente). El nombre es el de tabler.io/icons.
    Uso: <x-tramite.icon name="home" />   ·   relleno (solo la opción activa del menú): name="home-filled"
    Es decorativo: lo que significa va siempre escrito al lado o, si el botón es solo un ícono, en su aria-label.
--}}
@props(['name'])
<i {{ $attributes->merge(['class' => 'ti ti-' . $name]) }} aria-hidden="true"></i>
