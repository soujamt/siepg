{{--
    Layout base del módulo de trámite documentario.
    Usa Metronic 8.3.3 (demo1, dark sidebar) desde public/assets-tramite, más Alpine 3 y Livewire 2.
    No cargar nunca los assets de public/assets (Metronic 8.2 de SIEPG) en estas páginas: ambos definen KTMenu, KTDrawer, etc.

    Las páginas no extienden este archivo directamente, sino tramite.layouts.personal o tramite.layouts.estudiante.
    Cabecera de cada página: el breadcrumb arriba (las secciones que contienen la página, sin repetir su título),
    el título (sección titulo), una línea que explica la página (sección descripcion, opcional) y, a la derecha,
    los botones de la página (sección acciones).
    Variables opcionales que puede definir la página en un bloque php antes de las secciones:
      $breadcrumb    array ['Texto' => 'url' | null]
      $tramiteUsuario array ['nombre' => '', 'corto' => 'primer nombre y apellido', 'correo' => '',
                            'etiquetas' => ['Área', ...], 'salir' => 'url de cierre de sesión (POST)']
    La sección usuario-menu agrega opciones al menú del usuario, entre sus datos y "Cerrar sesión".
      $tramiteNotificaciones int
    Para mostrar un toast después de redirigir: ->with('toast', ['tipo' => 'success', 'mensaje' => '...'])
    El tema (claro, oscuro o sistema) se guarda en el navegador y es el mismo que usa SIEPG.
--}}
@php
    $tramiteUsuario = array_merge(['nombre' => 'Usuario', 'corto' => null, 'correo' => null, 'etiquetas' => [], 'salir' => '#'], $tramiteUsuario ?? []);
    $tramiteUsuario['corto'] = $tramiteUsuario['corto'] ?: $tramiteUsuario['nombre'];
    $tramiteIniciales = collect(explode(' ', trim($tramiteUsuario['corto'])))
        ->filter(fn($p) => mb_strlen($p) > 2)
        ->take(2)
        ->map(fn($p) => mb_strtoupper(mb_substr($p, 0, 1)))
        ->implode('');
    $breadcrumb = $breadcrumb ?? [];
    $tramiteNotificaciones = $tramiteNotificaciones ?? 0;
    $tramiteTemas = [
        'light' => ['Claro', 'sun'],
        'dark' => ['Oscuro', 'moon'],
        'system' => ['Sistema', 'desktop'],
    ];
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <title>@yield('title', 'Trámite documentario') | Escuela de Posgrado - UNU</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <link rel="shortcut icon" href="{{ asset('assets-tramite/media/logos/logo-pg.png') }}" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Inter:300,400,500,600,700&display=swap" />

    <link href="{{ asset('assets-tramite/plugins/global/plugins.bundle.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets-tramite/css/style.bundle.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets-tramite/plugins/boxicons/boxicons-filled.min.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets-tramite/css/tramite.css') }}?v={{ filemtime(public_path('assets-tramite/css/tramite.css')) }}"
        rel="stylesheet" type="text/css" />

    @stack('styles')
    @livewireStyles()
</head>

<body id="kt_app_body" data-kt-app-layout="dark-sidebar" data-kt-app-header-fixed="true"
    data-kt-app-sidebar-enabled="true" data-kt-app-sidebar-fixed="true" data-kt-app-sidebar-hoverable="true"
    data-kt-app-sidebar-push-header="true" data-kt-app-sidebar-push-toolbar="true"
    data-kt-app-sidebar-push-footer="true" data-kt-app-toolbar-enabled="true" class="app-default">
    <script>
        var defaultThemeMode = "light";
        var themeMode;
        if (document.documentElement) {
            if (document.documentElement.hasAttribute("data-bs-theme-mode")) {
                themeMode = document.documentElement.getAttribute("data-bs-theme-mode");
            } else {
                if (localStorage.getItem("data-bs-theme") !== null) {
                    themeMode = localStorage.getItem("data-bs-theme");
                } else {
                    themeMode = defaultThemeMode;
                }
            }
            if (themeMode === "system") {
                themeMode = window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
            }
            document.documentElement.setAttribute("data-bs-theme", themeMode);
        }
    </script>

    <div id="tramite-progreso"></div>

    <div class="d-flex flex-column flex-root app-root" id="kt_app_root">
        <div class="app-page flex-column flex-column-fluid" id="kt_app_page">

            {{-- Header --}}
            <div id="kt_app_header" class="app-header" data-kt-sticky="true"
                data-kt-sticky-activate="{default: true, lg: true}" data-kt-sticky-name="app-header-minimize"
                data-kt-sticky-offset="{default: '200px', lg: '0'}" data-kt-sticky-animation="false">
                <div class="app-container container-fluid d-flex align-items-stretch justify-content-between"
                    id="kt_app_header_container">
                    <div class="d-flex align-items-center d-lg-none ms-n3 me-1 me-md-2" title="Mostrar menú">
                        <div class="btn btn-icon btn-active-color-primary w-35px h-35px"
                            id="kt_app_sidebar_mobile_toggle">
                            <x-tramite.icon name="menu" class="fs-2 fs-md-1" />
                        </div>
                    </div>
                    <div class="d-flex align-items-center flex-grow-1 flex-lg-grow-0">
                        <a href="@yield('inicio-url', '#')" class="d-lg-none">
                            <img alt="Posgrado UNU" src="{{ asset('assets-tramite/media/logos/logo-pg.png') }}"
                                class="h-30px" />
                        </a>
                    </div>
                    <div class="d-flex align-items-stretch justify-content-between flex-lg-grow-1"
                        id="kt_app_header_wrapper">
                        <div class="d-none d-lg-flex align-items-center gap-2">
                            <x-tramite.icon name="folder" class="fs-2 text-primary" />
                            <span class="fs-5 fw-bold text-gray-800">Trámite documentario</span>
                        </div>
                        <div class="app-navbar flex-shrink-0 ms-auto">

                            {{-- Tema --}}
                            <div class="app-navbar-item ms-1 ms-md-4">
                                <a href="#"
                                    class="btn btn-icon btn-custom btn-icon-muted btn-active-light btn-active-color-primary w-35px h-35px"
                                    data-kt-menu-trigger="{default:'click', lg: 'hover'}" data-kt-menu-attach="parent"
                                    data-kt-menu-placement="bottom-end" title="Tema">
                                    <x-tramite.icon name="sun" class="theme-light-show fs-2" />
                                    <x-tramite.icon name="moon" class="theme-dark-show fs-2" />
                                </a>
                                <div class="menu menu-sub menu-sub-dropdown menu-column menu-rounded menu-title-gray-700 menu-icon-gray-500 menu-active-bg menu-state-color fw-semibold py-4 fs-base w-175px"
                                    data-kt-menu="true" data-kt-element="theme-mode-menu">
                                    @foreach ($tramiteTemas as $valor => [$texto, $icono])
                                        <div class="menu-item px-3 my-0">
                                            <a href="#" class="menu-link px-3 py-2" data-kt-element="mode"
                                                data-kt-value="{{ $valor }}">
                                                <span class="menu-icon" data-kt-element="icon">
                                                    <x-tramite.icon :name="$icono" class="fs-2" />
                                                </span>
                                                <span class="menu-title">{{ $texto }}</span>
                                            </a>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            {{-- Notificaciones --}}
                            <div class="app-navbar-item ms-1 ms-md-4">
                                <a href="@yield('notificaciones-url', '#')"
                                    class="btn btn-icon btn-custom btn-icon-muted btn-active-light btn-active-color-primary w-35px h-35px position-relative"
                                    title="Notificaciones">
                                    <x-tramite.icon name="bell" class="fs-2" />
                                    {{-- tramite.js lo actualiza sin recargar con el evento tramite-pendientes --}}
                                    <span data-tramite-pendientes="total" @class([
                                        'position-absolute top-0 start-100 translate-middle badge badge-circle badge-danger w-15px h-15px ms-n4 mt-3 fs-9',
                                        'd-none' => $tramiteNotificaciones <= 0,
                                    ])>{{ $tramiteNotificaciones }}</span>
                                </a>
                            </div>

                            {{-- Usuario --}}
                            <div class="app-navbar-item ms-1 ms-md-4" id="kt_header_user_menu_toggle">
                                <div class="cursor-pointer symbol symbol-35px" title="{{ $tramiteUsuario['nombre'] }}"
                                    data-kt-menu-trigger="{default: 'click', lg: 'hover'}"
                                    data-kt-menu-attach="parent" data-kt-menu-placement="bottom-end">
                                    <div class="symbol-label fs-6 fw-bold bg-light-primary text-primary">
                                        {{ $tramiteIniciales }}</div>
                                </div>
                                <div class="menu menu-sub menu-sub-dropdown menu-column menu-rounded menu-gray-800 menu-state-bg menu-state-color fw-semibold py-4 fs-6 w-300px tramite-menu-usuario"
                                    data-kt-menu="true">
                                    <div class="menu-item px-3">
                                        <div class="menu-content d-flex align-items-center gap-4 px-3">
                                            <div class="symbol symbol-50px symbol-circle flex-shrink-0">
                                                <div class="symbol-label fs-3 fw-bold bg-primary text-inverse-primary">
                                                    {{ $tramiteIniciales }}</div>
                                            </div>
                                            <div class="d-flex flex-column min-w-0">
                                                <span class="fw-bold fs-5 text-gray-900 text-truncate" title="{{ $tramiteUsuario['nombre'] }}">{{ $tramiteUsuario['corto'] }}</span>
                                                @if ($tramiteUsuario['correo'])
                                                    <span class="fw-semibold text-muted fs-7 text-truncate" title="{{ $tramiteUsuario['correo'] }}">{{ $tramiteUsuario['correo'] }}</span>
                                                @endif
                                            </div>
                                        </div>
                                        @if (count($tramiteUsuario['etiquetas']))
                                            <div class="d-flex flex-wrap gap-2 px-3 pt-1 pb-2">
                                                @foreach ($tramiteUsuario['etiquetas'] as $etiqueta)
                                                    <span class="badge badge-light-primary fw-semibold fs-8">{{ $etiqueta }}</span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                    <div class="separator my-2"></div>
                                    @hasSection('usuario-menu')
                                        @yield('usuario-menu')
                                        <div class="separator my-2"></div>
                                    @endif
                                    <div class="menu-item px-3">
                                        {{-- Por POST, para que otra página no pueda cerrar la sesión con un enlace.
                                             El botón se deshabilita al enviar, para no mandar el formulario dos veces. --}}
                                        <form method="POST" action="{{ $tramiteUsuario['salir'] }}" class="m-0"
                                            x-data="{ saliendo: false }" x-on:submit="saliendo = true">
                                            @csrf
                                            <button type="submit" class="menu-link tramite-salir px-5 w-100 border-0 bg-transparent text-start"
                                                x-bind:disabled="saliendo">
                                                <span class="menu-icon">
                                                    <x-tramite.icon name="arrow-out-right-square-half" class="fs-3" x-show="!saliendo" />
                                                    <span class="spinner-border spinner-border-sm" x-show="saliendo" style="display: none;"></span>
                                                </span>
                                                <span class="menu-title" x-text="saliendo ? 'Cerrando sesión…' : 'Cerrar sesión'">Cerrar sesión</span>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="app-wrapper flex-column flex-row-fluid" id="kt_app_wrapper">

                {{-- Sidebar --}}
                <div id="kt_app_sidebar" class="app-sidebar flex-column" data-kt-drawer="true"
                    data-kt-drawer-name="app-sidebar" data-kt-drawer-activate="{default: true, lg: false}"
                    data-kt-drawer-overlay="true" data-kt-drawer-width="265px" data-kt-drawer-direction="start"
                    data-kt-drawer-toggle="#kt_app_sidebar_mobile_toggle">
                    <div class="app-sidebar-logo px-6" id="kt_app_sidebar_logo">
                        <a href="@yield('inicio-url', '#')" class="d-flex align-items-center text-decoration-none">
                            {{-- Sin d-flex en el mismo elemento: su !important impediría ocultarlo al minimizar --}}
                            <div class="app-sidebar-logo-default">
                                <div class="d-flex align-items-center">
                                    <img alt="Posgrado UNU"
                                        src="{{ asset('assets-tramite/media/logos/logo-pg.png') }}" class="h-40px" />
                                    <div class="tramite-logo-texto d-flex flex-column ms-3 lh-sm">
                                        <span class="text-white fw-bold fs-6">Posgrado UNU</span>
                                        <span class="text-gray-500 fw-semibold fs-8">Trámite documentario</span>
                                    </div>
                                </div>
                            </div>
                            <img alt="Posgrado UNU" src="{{ asset('assets-tramite/media/logos/logo-pg.png') }}"
                                class="h-35px app-sidebar-logo-minimize" />
                        </a>
                        <div id="kt_app_sidebar_toggle"
                            class="app-sidebar-toggle btn btn-icon btn-sm btn-color-muted btn-active-color-primary h-30px w-30px position-absolute top-50 start-100 translate-middle rotate"
                            data-kt-toggle="true" data-kt-toggle-state="active" data-kt-toggle-target="body"
                            data-kt-toggle-name="app-sidebar-minimize" title="Contraer menú">
                            <x-tramite.icon name="chevrons-left" class="fs-3 rotate-180" />
                        </div>
                    </div>
                    <div class="app-sidebar-menu overflow-hidden flex-column-fluid">
                        <div id="kt_app_sidebar_menu_wrapper" class="app-sidebar-wrapper">
                            <div id="kt_app_sidebar_menu_scroll" class="scroll-y my-5 mx-3" data-kt-scroll="true"
                                data-kt-scroll-activate="true" data-kt-scroll-height="auto"
                                data-kt-scroll-dependencies="#kt_app_sidebar_logo, #kt_app_sidebar_footer"
                                data-kt-scroll-wrappers="#kt_app_sidebar_menu" data-kt-scroll-offset="5px"
                                data-kt-scroll-save-state="true">
                                <div class="menu menu-column menu-rounded menu-sub-indention fw-semibold fs-6"
                                    id="kt_app_sidebar_menu" data-kt-menu="true" data-kt-menu-expand="false">
                                    @yield('menu')
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="app-sidebar-footer flex-column-auto pt-2 pb-6 px-6" id="kt_app_sidebar_footer">
                        @yield('sidebar-footer')
                    </div>
                </div>

                {{-- Main --}}
                <div class="app-main flex-column flex-row-fluid" id="kt_app_main">
                    <div class="d-flex flex-column flex-column-fluid">
                        <div id="kt_app_toolbar" class="app-toolbar py-3 py-lg-6">
                            <div id="kt_app_toolbar_container"
                                class="app-container container-fluid d-flex flex-stack flex-wrap gap-3">
                                <div class="page-title d-flex flex-column justify-content-center me-3 min-w-0 tramite-cabecera">
                                    @if (count($breadcrumb))
                                        <ul class="breadcrumb breadcrumb-separatorless fw-semibold fs-7 mb-2">
                                            @foreach ($breadcrumb as $texto => $url)
                                                @if (!$loop->first)
                                                    <li class="breadcrumb-item">
                                                        <x-tramite.icon name="chevron-right" class="fs-7 text-gray-400" />
                                                    </li>
                                                @endif
                                                <li class="breadcrumb-item text-muted">
                                                    @if ($url)
                                                        <a href="{{ $url }}"
                                                            class="text-muted text-hover-primary">{{ $texto }}</a>
                                                    @else
                                                        {{ $texto }}
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    <h1 class="page-heading d-flex text-gray-900 fw-bold fs-3 flex-column justify-content-center my-0">
                                        @yield('titulo', 'Trámite documentario')</h1>
                                    @hasSection('descripcion')
                                        <p class="text-gray-600 fs-6 fw-semibold mb-0 mt-1">@yield('descripcion')</p>
                                    @endif
                                </div>
                                @hasSection('acciones')
                                    <div class="d-flex align-items-center flex-wrap gap-2 gap-lg-3">
                                        @yield('acciones')
                                    </div>
                                @endif
                            </div>
                        </div>
                        <div id="kt_app_content" class="app-content flex-column-fluid">
                            <div id="kt_app_content_container" class="app-container container-fluid">
                                @yield('content')
                            </div>
                        </div>
                    </div>

                    <div id="kt_app_footer" class="app-footer">
                        <div
                            class="app-container container-fluid d-flex flex-column flex-md-row flex-center flex-md-stack py-3">
                            <div class="text-gray-900 order-2 order-md-1">
                                <span class="text-muted fw-semibold me-1">{{ date('Y') }}&copy;</span>
                                <a href="https://www.unu.edu.pe/posgrado/index.php" target="_blank"
                                    class="text-gray-800 text-hover-primary">Escuela de Posgrado - UNU</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="kt_scrolltop" class="scrolltop" data-kt-scrolltop="true">
        <x-tramite.icon name="arrow-up" />
    </div>

    <script>
        var hostUrl = "{{ asset('assets-tramite') }}/";
        window.tramiteConfig = {
            debug: @js((bool) config('app.debug')),
            toast: @js(session('toast')),
        };
    </script>
    <script src="{{ asset('assets-tramite/plugins/global/plugins.bundle.js') }}"></script>
    <script src="{{ asset('assets-tramite/js/scripts.bundle.js') }}"></script>
    <script src="{{ asset('assets-tramite/js/tramite.js') }}?v={{ filemtime(public_path('assets-tramite/js/tramite.js')) }}"></script>

    @livewireScripts()
    {{-- Alpine va después de Livewire 2 para que $wire y entangle funcionen --}}
    <script defer src="{{ asset('assets-tramite/plugins/custom/alpine/alpine.min.js') }}"></script>
    @stack('scripts')
</body>

</html>
