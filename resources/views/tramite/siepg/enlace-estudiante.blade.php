{{--
    Enlace al módulo de trámite documentario en el sidebar de la plataforma del estudiante (Metronic 8.2).
    Uso: @include('tramite.siepg.enlace-estudiante')
--}}
<div class="menu-item">
    <a class="menu-link" href="{{ route('tramite.estudiante.inicio') }}">
        <span class="menu-icon">
            <i class="ki-outline ki-directbox-default fs-1"></i>
        </span>
        <span class="menu-title fw-semibold fs-4">Trámites y constancias</span>
    </a>
</div>
