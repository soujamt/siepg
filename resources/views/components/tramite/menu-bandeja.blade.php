{{--
    Una bandeja del menú lateral con sus colas debajo: dice qué espera y deja en esa pestaña desde cualquier pantalla.
    Si lo que se ve no es una de sus colas (un expediente, «Atendidos»), se marca la bandeja. Con el menú contraído queda su
    ícono con la suma de lo que espera a quien mira.

    seccion: «recepcion» o «evaluacion» (App\Services\Tramite\Pendientes::BANDEJAS)
    colas: las de App\Services\Tramite\Colas::menu(), cada una ['clave', 'texto', 'cantidad', 'tuya', 'tarde'].
    activa: la página es de esta bandeja · cola: la pestaña abierta (al cambiarla, tramite-menu.js mueve la marca).
--}}
@props(['seccion', 'colas' => [], 'activa' => false, 'cola' => null])
@php
    [$titulo, $icon, $relleno] = \App\Services\Tramite\Pendientes::BANDEJAS[$seccion];
    $href = route("tramite.personal.{$seccion}");
    $enRama = $activa && collect($colas)->contains('clave', $cola);
    $suma = collect($colas)->where('tuya', true)->sum('cantidad');
@endphp
<div class="menu-item menu-accordion show" data-menu-bandeja="{{ $activa ? 'aqui' : '' }}" data-menu-seccion="{{ $seccion }}">
    <a @class(['menu-link', 'aqui' => $enRama, 'active' => $activa && ! $enRama]) href="{{ $href }}" @if ($activa && ! $enRama) aria-current="page" @endif>
        <span class="menu-icon"><x-tramite.icon :name="$activa && $relleno ? $icon . '-filled' : $icon" /></span>
        <span class="menu-title">{{ $titulo }}</span>
        <span @class(['menu-badge tramite-sb-suma', 'mas' => $suma > 99]) @if ($suma === 0) hidden @endif>
            <span class="tramite-contador" data-menu-total title="{{ $suma }} {{ $suma === 1 ? 'espera' : 'esperan' }} tu atención">{{ $suma > 99 ? '99+' : $suma }}</span>
        </span>
    </a>
    <div class="menu-sub menu-sub-accordion show tramite-sb-ramas" role="group" aria-label="{{ $titulo }}">
        @foreach ($colas as $una)
            @php($abierta = $enRama && $una['clave'] === $cola)
            <div class="menu-item">
                <a @class(['menu-link', 'active' => $abierta]) href="{{ $href }}?pestana={{ $una['clave'] }}" data-cola-menu="{{ $una['clave'] }}"
                    @if ($abierta) aria-current="page" @endif>
                    <span class="menu-title">{{ $una['texto'] }}</span>
                    <x-tramite.menu-cuenta :cantidad="$una['cantidad']" :tuya="$una['tuya']" :tarde="$una['tarde']" />
                </a>
            </div>
        @endforeach
    </div>
</div>
