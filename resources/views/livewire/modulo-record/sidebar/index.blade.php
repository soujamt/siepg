<div id="kt_app_sidebar" class="app-sidebar flex-column" data-kt-drawer="true" data-kt-drawer-name="app-sidebar"
    data-kt-drawer-activate="{default: true, lg: false}" data-kt-drawer-overlay="true" data-kt-drawer-width="225px"
    data-kt-drawer-direction="start" data-kt-drawer-toggle="#kt_app_sidebar_mobile_toggle">
    <div class="app-sidebar-logo px-6" id="kt_app_sidebar_logo">
        <div>
            <img alt="Logo" src="{{ asset('assets/media/logos/logo-largo-light.png') }}" height="42"
                class="app-sidebar-logo-default theme-light-show">
            <img alt="Logo" src="{{ asset('assets/media/logos/logo-largo-dark.png') }}" height="42"
                class="app-sidebar-logo-default theme-dark-show">
            <img alt="Logo" src="{{ asset('assets/media/logos/logo-pg.png') }}" height="30"
                class="app-sidebar-logo-minimize">
        </div>
    </div>
    <div class="app-sidebar-menu overflow-hidden flex-column-fluid">
        <div id="kt_app_sidebar_menu_wrapper" class="app-sidebar-wrapper hover-scroll-overlay-y my-5"
            data-kt-scroll="true" data-kt-scroll-activate="true" data-kt-scroll-height="auto"
            data-kt-scroll-dependencies="#kt_app_sidebar_logo, #kt_app_sidebar_footer"
            data-kt-scroll-wrappers="#kt_app_sidebar_menu" data-kt-scroll-offset="5px" data-kt-scroll-save-state="true">
            <div class="menu menu-column menu-rounded menu-sub-indention px-3" id="#kt_app_sidebar_menu"
                data-kt-menu="true" data-kt-menu-expand="false">

                <div class="menu-item">
                    <div class="mb-5 d-flex flex-column gap-4">
                        <div class="symbol symbol-100px text-center">
                            <img src="{{ $avatar }}" alt="avatar" />
                        </div>
                        <span class="fs-2 fw-bold text-center">
                            {{ $usuario->usuario_nombre }}
                        </span>
                        <span class="badge badge-light-primary py-4 d-flex justify-content-center fs-7">
                            RECORDS ACADEMICOS
                        </span>
                        <form method="POST" action="{{ route('salir') }}">
                            @csrf
                            <button type="submit"
                                class="btn btn-flex flex-center btn-dark btn-custom text-nowrap px-0 h-40px w-100">
                                <span class="btn-label">
                                    Cerrar sesión
                                </span>
                            </button>
                        </form>
                    </div>
                    <hr>
                </div>

                {{-- Inicio --}}
                <div class="menu-item">
                    <a class="menu-link {{ request()->routeIs('record.*') ? 'active shadow-sm border border-secondary' : 'border border-white' }}"
                        href="{{ route('record.inicio') }}">
                        <span class="menu-icon">
                            <span class="svg-icon svg-icon-2">
                                <i class="ki-outline ki-abstract-28 fs-2"></i>
                            </span>
                        </span>
                        <span class="menu-title fs-2">
                            Inicio
                        </span>
                    </a>
                </div>
                @include('tramite.siepg.enlace-personal', ['tamano' => 'fs-2'])
            </div>
        </div>
    </div>
</div>
