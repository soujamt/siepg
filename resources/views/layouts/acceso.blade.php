{{--
    Pantalla de inicio de sesión del personal (/login) y de la Plataforma del Estudiante (/plataforma/login).
    Metronic 8.3.3 (assets-tramite) más acceso.css. Cada login lo usa con
    @extends('layouts.acceso', ['login' => 'personal' | 'estudiantes']) y pone su formulario en 'content'.
--}}
<!DOCTYPE html>
<html lang="es">

<head>
    <title>@yield('titulo') · Escuela de Posgrado UNU</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <link rel="shortcut icon" href="{{ asset('assets-tramite/media/logos/logo-pg.png') }}" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Inter:400,500,600,700&display=swap" />
    <link href="{{ asset('assets-tramite/css/style.bundle.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets-tramite/css/acceso.css') }}?v={{ filemtime(public_path('assets-tramite/css/acceso.css')) }}"
        rel="stylesheet" type="text/css" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles()

    {{-- Tema claro u oscuro antes de pintar, para que no parpadee --}}
    <script>
        (function () {
            var tema = localStorage.getItem('data-bs-theme') || 'light';
            if (tema === 'system') {
                tema = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            }
            document.documentElement.setAttribute('data-bs-theme', tema);
        })();
    </script>
</head>

<body id="kt_body" class="app-blank" data-login="{{ $login }}">
    <div class="d-flex flex-column flex-root" id="kt_app_root">
        <div class="d-flex flex-column flex-lg-row flex-column-fluid">

            {{-- Panel de la Escuela; en celular queda como cabecera --}}
            <aside class="acceso-panel d-flex flex-column p-10 p-lg-15">
                <div class="acceso-identidad d-flex flex-column align-items-start my-lg-auto">
                    <img class="acceso-escudo" src="{{ asset('assets-tramite/media/logos/logo-pg.png') }}"
                        alt="Escudo de la Escuela de Posgrado de la UNU" />
                    <div>
                        <div class="acceso-institucion acceso-suave fs-8 fw-bold text-uppercase ls-2 mt-8 mb-1">
                            Universidad Nacional de Ucayali
                        </div>
                        <div class="acceso-escuela fs-2hx fw-bold lh-sm">Escuela de Posgrado</div>
                    </div>
                    <div class="acceso-sistema mt-12">
                        @if ($login === 'estudiantes')
                            <div class="fs-3 fw-semibold mb-2">Plataforma del Estudiante</div>
                            <p class="acceso-suave fs-5 lh-lg mw-400px mb-0">
                                Tu matrícula, tus pagos y tus trámites y constancias, desde donde estés.
                            </p>
                        @else
                            <div class="fs-3 fw-semibold mb-2">SIEPG · Sistema Integrado</div>
                            <p class="acceso-suave fs-5 lh-lg mw-400px mb-0">
                                Admisión, matrícula, docentes, pagos y trámite documentario, en un solo lugar.
                            </p>
                        @endif
                    </div>
                </div>
                <div class="acceso-pie acceso-suave fs-7">
                    © {{ now()->year }} Escuela de Posgrado ·
                    <a href="https://www.unu.edu.pe/posgrado/index.php" target="_blank" rel="noopener">Página de la Escuela</a>
                </div>
            </aside>

            <main class="acceso-formulario d-flex flex-column flex-lg-row-fluid align-items-center justify-content-center p-8 p-lg-10">
                <div class="w-100 mw-400px">
                    @yield('content')

                    <div class="acceso-pie-movil text-center text-gray-700 fs-7 mt-10">
                        © {{ now()->year }} Escuela de Posgrado ·
                        <a href="https://www.unu.edu.pe/posgrado/index.php" target="_blank" rel="noopener"
                            class="acceso-enlace">Página de la Escuela</a>
                    </div>
                </div>
            </main>
        </div>
    </div>

    @livewireScripts()

    {{-- Botón para ver la contraseña (x-acceso.campo-clave). Por delegación, para que siga funcionando
         después de que Livewire vuelva a pintar el formulario --}}
    <script>
        document.addEventListener('click', function (evento) {
            var boton = evento.target.closest('[data-acceso-ver-clave]');
            if (!boton) {
                return;
            }
            var campo = document.getElementById(boton.getAttribute('aria-controls'));
            var ver = campo.type === 'password';
            campo.type = ver ? 'text' : 'password';
            boton.setAttribute('aria-pressed', ver ? 'true' : 'false');
            boton.setAttribute('aria-label', ver ? 'Ocultar contraseña' : 'Mostrar contraseña');
        });
    </script>
</body>

</html>
