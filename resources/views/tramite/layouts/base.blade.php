{{--
    Layout base del módulo de trámite documentario.
    Usa Metronic 8.3.3 (demo1, menú oscuro) desde public/assets-tramite, más Alpine 3 y Livewire 2.
    No cargar nunca los assets de public/assets (Metronic 8.2 de SIEPG) en estas páginas: ambos definen KTMenu, KTDrawer, etc.

    Las páginas no extienden este archivo directamente, sino tramite.layouts.personal o tramite.layouts.estudiante.

    Cada página define:
      sección titulo       el título grande y, al final de la ruta de la barra, dónde está quien mira
      sección descripcion  una línea que explica la página (opcional)
      sección acciones     los botones o el estado, a la derecha del título (opcional)
      sección content      el contenido, sobre el fondo gris
    o, si un componente de Livewire cambia su propio encabezado, la sección «pantalla» en lugar de esas tres: el componente
    pone <x-tramite.pagina> como su elemento raíz.

    Variables opcionales, en un bloque php antes de las secciones:
      $breadcrumb    ['Texto' => 'url' | null]: las páginas que contienen a esta; la actual se agrega sola
      $migaActual    cómo se llama esta página en la ruta, si no es su título (el código de un expediente)
      $tramiteVolver ['texto' => '…', 'url' => '…']: el regreso en el celular
      $tramiteIlustra la figura de la bienvenida (x-tramite.pagina)
      $tramiteUsuario ['nombre' => '', 'corto' => 'primer nombre y apellido', 'detalle' => 'su área o su programa', 'salir' => 'url (POST)']
      $tramiteAvisos  ['total' => 0, 'filas' => [], 'pie' => null]: lo de la campanita (x-tramite.avisos)
      $tramiteRol     'personal' o 'estudiante': pone el color principal
      $tramiteVentanilla  a dónde pregunta el buscador de la barra (tramite-ventanilla.js); solo el personal lo tiene
    Para mostrar un aviso después de redirigir: ->with('toast', ['tipo' => 'success', 'mensaje' => '...'])
    El tema (claro, oscuro o sistema) se guarda en el navegador y es el mismo que usa SIEPG.
--}}
@php
    $tramiteRol = $tramiteRol ?? 'personal';
    $tramiteUsuario = array_merge(['nombre' => 'Usuario', 'corto' => null, 'detalle' => '', 'salir' => '#'], $tramiteUsuario ?? []);
    $tramiteUsuario['corto'] = $tramiteUsuario['corto'] ?: $tramiteUsuario['nombre'];
    $tramiteIniciales = \App\Services\Tramite\Texto::iniciales($tramiteUsuario['corto']);
    $tramiteAvisos = array_merge(['total' => 0, 'filas' => [], 'pie' => null], $tramiteAvisos ?? []);
    $migas = $breadcrumb ?? [];
    $migaActual = $migaActual ?? html_entity_decode(strip_tags($__env->yieldContent('titulo', 'Trámite documentario')), ENT_QUOTES);
    $tramiteSubtitulo = $tramiteRol === 'estudiante' ? 'Plataforma del Estudiante' : 'Trámite documentario';
    $tramiteTemas = [
        'light' => ['Claro', 'sun'],
        'dark' => ['Oscuro', 'moon'],
        'system' => ['Sistema', 'device-desktop'],
    ];
    $propio = fn (string $archivo) => asset("assets-tramite/{$archivo}") . '?v=' . filemtime(public_path("assets-tramite/{$archivo}"));
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <title>@yield('title', 'Trámite documentario') | Escuela de Posgrado - UNU</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <link rel="shortcut icon" href="{{ asset('assets-tramite/media/logos/logo-pg.png') }}" />
    @include('tramite.layouts.fuentes')

    <link href="{{ asset('assets-tramite/plugins/global/plugins.bundle.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets-tramite/css/style.bundle.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ $propio('css/tramite.css') }}" rel="stylesheet" type="text/css" />

    @stack('styles')
    @livewireStyles()
</head>

<body id="kt_app_body" data-tramite-rol="{{ $tramiteRol }}" data-kt-app-layout="dark-sidebar" data-kt-app-header-fixed="true"
    data-kt-app-sidebar-enabled="true" data-kt-app-sidebar-fixed="true" data-kt-app-sidebar-push-header="true"
    data-kt-app-sidebar-push-toolbar="true" data-kt-app-sidebar-push-footer="true" data-kt-app-toolbar-enabled="true"
    class="app-default">
    <script>
        var defaultThemeMode = "light";
        var themeMode = localStorage.getItem("data-bs-theme") || defaultThemeMode;
        if (themeMode === "system") {
            themeMode = window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
        }
        document.documentElement.setAttribute("data-bs-theme", themeMode);
        // Metronic guarda en esta cookie si dejaste el menú contraído: se lee antes de pintar, para que no salte
        if (document.cookie.indexOf("sidebar_minimize_state=on") !== -1) {
            document.body.setAttribute("data-kt-app-sidebar-minimize", "on");
        }
    </script>

    <div id="tramite-progreso"></div>
    <a href="#kt_app_content" class="tramite-saltar">Saltar al contenido</a>

    <div class="d-flex flex-column flex-root app-root" id="kt_app_root">
        <div class="app-page flex-column flex-column-fluid" id="kt_app_page">

            {{-- Barra de arriba: el botón del menú, la ruta hasta esta página y, a la derecha, el buscador, el tema y los avisos --}}
            <header id="kt_app_header" class="app-header" data-kt-sticky="true" data-kt-sticky-activate="{default: true, lg: true}"
                data-kt-sticky-name="app-header-minimize" data-kt-sticky-offset="{default: '200px', lg: '0'}" data-kt-sticky-animation="false">
                <div class="app-container container-fluid d-flex align-items-stretch justify-content-between" id="kt_app_header_container">
                    <div class="d-flex align-items-center flex-grow-1 min-w-0" id="kt_app_header_wrapper">
                        <button type="button" class="btn btn-icon tramite-disparador d-lg-none" id="kt_app_sidebar_mobile_toggle"
                            aria-label="Mostrar el menú" aria-expanded="false" aria-controls="kt_app_sidebar"><x-tramite.icon name="layout-sidebar" /></button>
                        <button type="button" id="kt_app_sidebar_toggle" class="btn btn-icon tramite-disparador d-none d-lg-inline-flex"
                            data-kt-toggle="true" data-kt-toggle-state="active" data-kt-toggle-target="body" data-kt-toggle-name="app-sidebar-minimize"
                            aria-label="Menú lateral completo" aria-expanded="true" aria-controls="kt_app_sidebar"><x-tramite.icon name="layout-sidebar" /></button>
                        <span class="tramite-separador-v" aria-hidden="true"></span>
                        <a href="@yield('inicio-url', '#')" class="d-lg-none me-auto">
                            <img alt="Escuela de Posgrado" src="{{ asset('assets-tramite/media/logos/logo-pg.png') }}" class="h-30px" /></a>
                        <nav class="d-none d-lg-flex min-w-0" aria-label="Estás en">
                            <ol class="breadcrumb breadcrumb-separatorless tramite-migas">
                                @foreach ($migas as $texto => $url)
                                    @unless ($loop->first)
                                        <li class="breadcrumb-item" aria-hidden="true"><x-tramite.icon name="chevron-right" /></li>
                                    @endunless
                                    <li class="breadcrumb-item text-muted">
                                        @if ($url)
                                            <a href="{{ $url }}" class="text-muted text-hover-primary">{{ $texto }}</a>
                                        @else
                                            {{ $texto }}
                                        @endif
                                    </li>
                                @endforeach
                                @if (count($migas))
                                    <li class="breadcrumb-item" aria-hidden="true"><x-tramite.icon name="chevron-right" /></li>
                                @endif
                                <li class="breadcrumb-item actual" aria-current="page">{{ $migaActual }}</li>
                            </ol>
                        </nav>
                    </div>
                    <div class="app-navbar flex-shrink-0 ms-auto">
                        @yield('barra')
                        <div class="app-navbar-item ms-1 ms-md-2">
                            <button type="button" class="btn btn-icon btn-custom btn-icon-muted btn-active-light btn-active-color-primary w-40px h-40px"
                                data-kt-menu-trigger="click" data-kt-menu-attach="parent" data-kt-menu-placement="bottom-end" aria-expanded="false" aria-label="Tema">
                                <x-tramite.icon name="sun" class="theme-light-show fs-2" /><x-tramite.icon name="moon" class="theme-dark-show fs-2" /></button>
                            <div class="menu menu-sub menu-sub-dropdown menu-column menu-rounded menu-title-gray-700 menu-icon-gray-500 menu-active-bg menu-state-color fw-semibold py-4 fs-base w-175px"
                                data-kt-menu="true" data-kt-element="theme-mode-menu">
                                @foreach ($tramiteTemas as $valor => [$texto, $icono])
                                    <div class="menu-item px-3 my-0">
                                        <a href="#" class="menu-link px-3 py-2" data-kt-element="mode" data-kt-value="{{ $valor }}">
                                            <span class="menu-icon" data-kt-element="icon"><x-tramite.icon :name="$icono" class="fs-2" /></span>
                                            <span class="menu-title">{{ $texto }}</span>
                                        </a>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="app-navbar-item ms-1 ms-md-2">
                            {{-- Sin nada pendiente no hay número: un «0» llama la atención sobre nada --}}
                            <button type="button" class="btn btn-icon btn-custom btn-icon-muted btn-active-light btn-active-color-primary w-40px h-40px position-relative"
                                data-kt-menu-trigger="click" data-kt-menu-attach="parent" data-kt-menu-placement="bottom-end" aria-expanded="false"
                                aria-label="Avisos: {{ $tramiteAvisos['total'] ? $tramiteAvisos['total'] . ' ' . Str::plural('pendiente', $tramiteAvisos['total']) : 'nada pendiente' }}" data-avisos-boton>
                                <x-tramite.icon name="bell" class="fs-2" />
                                <span class="tramite-campana-numero tramite-contador" data-avisos-numero @if (! $tramiteAvisos['total']) hidden @endif>{{ $tramiteAvisos['total'] }}</span>
                            </button>
                            <x-tramite.avisos :filas="$tramiteAvisos['filas']" :total="$tramiteAvisos['total']" :pie="$tramiteAvisos['pie']"
                                :cosa="$tramiteRol === 'estudiante' ? 'trámite' : 'expediente'" />
                        </div>
                    </div>
                </div>
            </header>

            <div class="app-wrapper flex-column flex-row-fluid" id="kt_app_wrapper">

                {{-- Menú lateral: arriba el escudo, en medio las opciones y, al pie, el regreso a SIEPG y la cuenta --}}
                <div id="kt_app_sidebar" class="app-sidebar flex-column" data-kt-drawer="true" data-kt-drawer-name="app-sidebar"
                    data-kt-drawer-activate="{default: true, lg: false}" data-kt-drawer-overlay="true" data-kt-drawer-width="290px"
                    data-kt-drawer-direction="start" data-kt-drawer-toggle="#kt_app_sidebar_mobile_toggle">
                    <div class="app-sidebar-logo tramite-sb-cab" id="kt_app_sidebar_logo">
                        <a href="@yield('inicio-url', '#')" class="tramite-sb-marca" aria-label="Escuela de Posgrado · {{ $tramiteSubtitulo }}: inicio">
                            <img alt="" src="{{ asset('assets-tramite/media/logos/logo-pg.png') }}" class="tramite-sb-escudo" />
                            <span class="tramite-sb-texto"><span class="nombre">Escuela de Posgrado</span><span class="sub">{{ $tramiteSubtitulo }}</span></span>
                        </a>
                        <button type="button" class="btn btn-icon tramite-sb-cerrar d-lg-none" data-kt-drawer-dismiss="true" aria-label="Cerrar el menú"><x-tramite.icon name="x" /></button>
                    </div>
                    <div class="app-sidebar-menu overflow-hidden flex-column-fluid">
                        <div id="kt_app_sidebar_menu_wrapper" class="app-sidebar-wrapper">
                            <div id="kt_app_sidebar_menu_scroll" class="scroll-y tramite-sb-rollo" data-kt-scroll="true" data-kt-scroll-activate="true"
                                data-kt-scroll-height="auto" data-kt-scroll-dependencies="#kt_app_sidebar_logo, #kt_app_sidebar_footer"
                                data-kt-scroll-wrappers="#kt_app_sidebar_menu" data-kt-scroll-offset="5px">
                                <nav class="menu menu-column menu-rounded fs-6" id="kt_app_sidebar_menu" data-kt-menu="true" aria-label="Menú del módulo">
                                    @yield('menu')
                                </nav>
                            </div>
                        </div>
                    </div>
                    <div class="app-sidebar-footer tramite-sb-pie flex-column-auto" id="kt_app_sidebar_footer">
                        @hasSection('volver')
                            <div class="menu menu-column menu-rounded fs-6">@yield('volver')</div>
                        @endif
                        <div class="tramite-sb-cuenta">
                            <button type="button" class="tramite-sb-usuario" data-kt-menu-trigger="click" data-kt-menu-attach="parent"
                                data-kt-menu-placement="{default: 'top-start', lg: 'right-end'}" data-kt-menu-offset="{default: '0, 6', lg: '0, 16'}" aria-expanded="false"
                                aria-label="Tu cuenta: {{ $tramiteUsuario['nombre'] }}{{ $tramiteUsuario['detalle'] ? ', ' . $tramiteUsuario['detalle'] : '' }}"
                                data-globo="{{ $tramiteUsuario['corto'] }}" data-globo-detalle="{{ $tramiteUsuario['detalle'] }}">
                                <span class="tramite-sb-avatar" aria-hidden="true">{{ $tramiteIniciales }}</span>
                                <span class="tramite-sb-texto"><span class="nombre">{{ $tramiteUsuario['corto'] }}</span><span class="sub">{{ $tramiteUsuario['detalle'] }}</span></span>
                                <x-tramite.icon name="selector" class="tramite-sb-flechas" />
                            </button>
                            <div class="menu menu-sub menu-sub-dropdown menu-column menu-rounded menu-gray-800 menu-state-bg menu-state-color fw-semibold py-3 fs-6 w-250px" data-kt-menu="true">
                                <div class="menu-item px-3">
                                    <div class="menu-content d-flex align-items-center gap-3 px-3 py-2">
                                        <span class="tramite-sb-avatar flex-none" aria-hidden="true">{{ $tramiteIniciales }}</span>
                                        <div class="d-flex flex-column min-w-0">
                                            <span class="fw-bold fs-6 text-gray-900">{{ $tramiteUsuario['nombre'] }}</span>
                                            <span class="text-muted fs-7">{{ $tramiteUsuario['detalle'] }}</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="separator my-2"></div>
                                @hasSection('usuario-menu')
                                    @yield('usuario-menu')
                                @endif
                                <div class="menu-item px-3">
                                    {{-- Por POST, para que otra página no pueda cerrar la sesión con un enlace --}}
                                    <form method="POST" action="{{ $tramiteUsuario['salir'] }}" class="m-0" x-data="{ saliendo: false }" x-on:submit="saliendo = true">
                                        @csrf
                                        <button type="submit" class="menu-link px-3 tramite-salir w-100 border-0 bg-transparent text-start" x-bind:disabled="saliendo">
                                            <span class="menu-icon">
                                                <x-tramite.icon name="logout" class="fs-3" x-show="!saliendo" />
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

                <main class="app-main flex-column flex-row-fluid" id="kt_app_main">
                    @hasSection('pantalla')
                        @yield('pantalla')
                    @else
                        <x-tramite.pagina :titulo="new \Illuminate\Support\HtmlString($__env->yieldContent('titulo', 'Trámite documentario'))"
                            :descripcion="$__env->hasSection('descripcion') ? new \Illuminate\Support\HtmlString($__env->yieldContent('descripcion')) : null"
                            :volver="$tramiteVolver ?? null" :ilustra="$tramiteIlustra ?? null">
                            <x-slot name="acciones">@yield('acciones')</x-slot>
                            @yield('content')
                        </x-tramite.pagina>
                    @endif

                    <footer id="kt_app_footer" class="app-footer">
                        <div class="app-container container-fluid d-flex flex-column flex-md-row flex-center flex-md-stack py-4">
                            <div class="text-gray-800"><span class="text-muted fw-semibold me-1">{{ date('Y') }}&copy;</span>Escuela de Posgrado&nbsp;· Universidad Nacional de Ucayali</div>
                        </div>
                    </footer>
                </main>
            </div>
        </div>
    </div>

    <script>
        var hostUrl = "{{ asset('assets-tramite') }}/";
        window.tramiteConfig = {
            debug: @js((bool) config('app.debug')),
            toast: @js(session('toast')),
            ventanilla: @js($tramiteVentanilla ?? null),
        };
    </script>
    <script src="{{ asset('assets-tramite/plugins/global/plugins.bundle.js') }}"></script>
    <script src="{{ asset('assets-tramite/js/scripts.bundle.js') }}"></script>
    <script src="{{ $propio('js/tramite.js') }}"></script>
    <script src="{{ $propio('js/tramite-teclado.js') }}"></script>
    <script src="{{ $propio('js/tramite-menu.js') }}"></script>
    <script src="{{ $propio('js/tramite-ventana.js') }}"></script>
    <script src="{{ $propio('js/tramite-expediente.js') }}"></script>
    @if (! empty($tramiteVentanilla))
        <script src="{{ $propio('js/tramite-ventanilla.js') }}"></script>
    @endif
    @if ($tramiteRol === 'estudiante')
        <script src="{{ $propio('js/tramite-archivo.js') }}"></script>
    @endif
    @can('tramite.administrar')
        <script src="{{ $propio('js/tramite-archivo.js') }}"></script>
        <script src="{{ $propio('js/tramite-administracion.js') }}"></script>
    @endcan

    @livewireScripts()
    {{-- Alpine va después de Livewire 2 para que $wire y entangle funcionen --}}
    <script defer src="{{ asset('assets-tramite/plugins/custom/alpine/alpine.min.js') }}"></script>
    @stack('scripts')
</body>

</html>
