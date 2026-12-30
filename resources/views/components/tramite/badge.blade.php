{{-- Una etiqueta con su ícono: el color nunca va solo. Uso: <x-tramite.badge tono="success" icono="circle-check">Validado</x-tramite.badge>
     tono: light (neutra), success, danger, warning o cerrado --}}
@props(['tono' => 'light', 'icono' => null])
<span {{ $attributes->class(['badge', $tono === 'light' ? 'badge-light' : "badge-light-{$tono}"]) }}>@if ($icono)<x-tramite.icon :name="$icono" />@endif{{ $slot }}</span>
