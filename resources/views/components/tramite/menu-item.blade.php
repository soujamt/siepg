{{--
    Una opción del menú lateral.
    Uso: <x-tramite.menu-item :href="route('tramite.personal.inicio')" icon="home" titulo="Inicio" :active="true" relleno />
    relleno: abierta, usa la versión rellena de su ícono (si Tabler la tiene) · cantidad: lo que espera a quien mira ·
    contador: su clave en el evento «tramite-pendientes», que cambia ese número sin recargar ·
    fuera: sale del módulo hacia otra parte de SIEPG, y lo dice una flecha.
--}}
@props(['href' => '#', 'icon', 'titulo', 'active' => false, 'relleno' => false, 'cantidad' => 0, 'contador' => null, 'fuera' => false])
<div class="menu-item">
    <a @class(['menu-link', 'active' => $active]) href="{{ $href }}" @if ($active) aria-current="page" @endif @if ($contador) data-cola-menu="{{ $contador }}" @endif>
        <span class="menu-icon"><x-tramite.icon :name="$active && $relleno ? $icon . '-filled' : $icon" /></span>
        <span class="menu-title">{{ $titulo }}</span>
        <x-tramite.menu-cuenta :cantidad="$cantidad" />
        @if ($fuera)
            <span class="tramite-sb-fuera" title="Se abre en SIEPG"><x-tramite.icon name="arrow-up-right" /><span class="visually-hidden"> (se abre en SIEPG)</span></span>
        @endif
    </a>
</div>
