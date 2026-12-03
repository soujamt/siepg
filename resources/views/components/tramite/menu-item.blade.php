{{--
    Enlace del sidebar del módulo de trámites. Uso: <x-tramite.menu-item href="#" icon="home" titulo="Inicio" :active="true" :badge="3" />
    Con contador="recepcion", el número se actualiza sin recargar cuando llega el evento tramite-pendientes (tramite.js).
--}}
@props(['href' => '#', 'icon', 'titulo', 'active' => false, 'badge' => null, 'contador' => null])
<div class="menu-item">
    <a class="menu-link {{ $active ? 'active' : '' }}" href="{{ $href }}">
        <span class="menu-icon">
            <x-tramite.icon :name="$icon" class="fs-2" />
        </span>
        <span class="menu-title">{{ $titulo }}</span>
        @if ($badge || $contador)
            <span @class(['menu-badge', 'd-none' => ! $badge]) @if ($contador) data-tramite-pendientes="{{ $contador }}" @endif>
                <span class="badge badge-danger badge-circle fw-bold fs-8">{{ $badge ?: 0 }}</span>
            </span>
        @endif
    </a>
</div>
