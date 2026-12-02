{{-- Icono Keenicons del módulo de trámites: siempre en estilo solid. Uso: <x-tramite.icon name="home" class="fs-2" /> --}}
@props(['name'])
<i {{ $attributes->merge(['class' => 'ki-solid ki-' . $name]) }}></i>
