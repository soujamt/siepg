{{-- Enlace del sidebar del módulo de trámites. Uso: <x-tramite.menu-item href="#" icon="home" titulo="Inicio" :active="true" :badge="3" /> --}}
@props(['href' => '#', 'icon', 'titulo', 'active' => false, 'badge' => null])
<div class="menu-item">
    <a class="menu-link {{ $active ? 'active' : '' }}" href="{{ $href }}">
        <span class="menu-icon">
            <x-tramite.icon :name="$icon" class="fs-2" />
        </span>
        <span class="menu-title">{{ $titulo }}</span>
        @if ($badge)
            <span class="menu-badge">
                <span class="badge badge-danger badge-circle fw-bold fs-8">{{ $badge }}</span>
            </span>
        @endif
    </a>
</div>
