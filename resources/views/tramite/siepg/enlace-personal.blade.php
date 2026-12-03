{{--
    Enlace al módulo de trámite documentario en los sidebars del personal de SIEPG (Metronic 8.2).
    Solo lo ve quien pertenece a un área del trámite. Uso: @include('tramite.siepg.enlace-personal')
--}}
@if (Gate::forUser(auth('usuario')->user())->allows('tramite.personal'))
    <div class="menu-item">
        <a class="menu-link" href="{{ route('tramite.personal.inicio') }}">
            <span class="menu-icon">
                <i class="ki-outline ki-file-sheet fs-1"></i>
            </span>
            <span class="menu-title fw-semibold fs-4">Trámite documentario</span>
        </a>
    </div>
@endif
