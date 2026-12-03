{{--
    Ícono del módulo de trámites: Boxicons, estilo Filled (public/assets-tramite/plugins/boxicons).
    El nombre es el de boxicons.com sin el prefijo "bx-". Uso: <x-tramite.icon name="home" class="fs-2" />
--}}
@props(['name'])
<i {{ $attributes->merge(['class' => 'bxf bx-' . $name . ' tramite-icono']) }} aria-hidden="true"></i>
