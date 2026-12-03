{{--
    Días hábiles que lleva un expediente en su paso actual (App\Services\Tramite\Espera).
    A tiempo, en gris; desde Espera::ALERTA días, con fondo ámbar, y desde Espera::DEMORA, rojo.
    El texto queda en gris oscuro para que se lea bien: el color va en el fondo y en el ícono, que cambia con el nivel.
    Uso: <x-tramite.espera :espera="$expediente->espera()" />  (con null, una raya: el expediente ya terminó)
--}}
@props(['espera'])
@php($nivel = $espera?->nivel())
@if ($espera === null)
    <span {{ $attributes->merge(['class' => 'text-muted']) }}>—</span>
@elseif ($nivel)
    <span {{ $attributes->merge(['class' => "badge bg-light-{$nivel} text-gray-800 fw-bold d-inline-flex align-items-center gap-1 text-nowrap"]) }}
        title="{{ $espera->detalle() }}">
        <x-tramite.icon :name="$espera->icono()" class="tramite-badge-icono text-{{ $nivel }}" />{{ $espera->texto() }}
    </span>
@else
    <span {{ $attributes->merge(['class' => 'd-inline-flex align-items-center gap-1 text-gray-700 fw-semibold text-nowrap']) }}
        title="{{ $espera->detalle() }}">
        <x-tramite.icon :name="$espera->icono()" class="text-gray-500" />{{ $espera->texto() }}
    </span>
@endif
