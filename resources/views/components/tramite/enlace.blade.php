{{--
    Un enlace con forma de botón. Uso: <x-tramite.enlace :href="route('…')" icono="eye" tamano="sm">Ver</x-tramite.enlace>
    icono, al-final, color y tamano, como en x-tramite.boton. Al pulsarlo, tramite.js lo deshabilita hasta que cargue la otra página.
--}}
@props(['href', 'icono' => null, 'alFinal' => null, 'color' => 'light', 'tamano' => null])
@php($alFinal ??= $icono === 'chevron-right')
<a href="{{ $href }}" {{ $attributes->class(['btn', "btn-{$color}", "btn-{$tamano}" => $tamano]) }}>
    @if ($icono && ! $alFinal)<x-tramite.icon :name="$icono" />@endif{{ $slot }}@if ($icono && $alFinal)<x-tramite.icon :name="$icono" class="ti-fin" />@endif
</a>
