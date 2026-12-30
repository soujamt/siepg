{{--
    Ingresó bien a SIEPG, pero todavía no pertenece a un área del trámite (App\Exceptions\Tramite\PaginasDeError). Va sin el menú del
    módulo, porque no tiene ninguna bandeja que ofrecerle: dice qué falta y a quién pedírselo.
    Usa: nombre (el primero), administran (nombres; vacío si no hay nadie) e inicioSiepg (null si no tiene un módulo ahí).
--}}
<!DOCTYPE html>
<html lang="es">

<head>
    <title>Todavía no perteneces a un área del trámite | Escuela de Posgrado - UNU</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <link rel="shortcut icon" href="{{ asset('assets-tramite/media/logos/logo-pg.png') }}" />
    @include('tramite.layouts.fuentes')
    <link href="{{ asset('assets-tramite/css/style.bundle.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets-tramite/css/tramite.css') }}?v={{ filemtime(public_path('assets-tramite/css/tramite.css')) }}" rel="stylesheet" type="text/css" />
</head>

<body id="kt_body" class="app-blank" data-tramite-rol="personal">
    <script>
        var tema = localStorage.getItem('data-bs-theme') || 'light';
        document.documentElement.setAttribute('data-bs-theme', tema !== 'system' ? tema : window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    </script>
    <main class="tramite-fuera">
        <div class="caja">
            <img src="{{ asset('assets-tramite/media/logos/logo-pg.png') }}" width="350" height="420" alt="Escuela de Posgrado de la UNU" />
            <h1>Todavía no perteneces a un área del trámite</h1>
            <p>Ingresaste bien a SIEPG{{ $nombre !== '' ? ", {$nombre}" : '' }}. Para atender constancias falta que te agreguen a Secretaría, Coordinación, Contabilidad o Administración del módulo.</p>
            <p class="tramite-ojo"><x-tramite.icon name="users-group" /><span>
                @if ($administran === [])
                    Pídeselo a quien administra SIEPG: todavía nadie administra el módulo.
                @else
                    Pídeselo a {!! implode(' o a ', array_map(fn (string $una) => '<b>' . e($una) . '</b>', $administran)) !!}, que {{ count($administran) === 1 ? 'administra el módulo: lo hace' : 'administran el módulo: lo hacen' }} en «Personal por área» y entras en el momento.
                @endif
            </span></p>
            <div class="tramite-acciones">
                @if ($inicioSiepg)
                    <x-tramite.enlace :href="$inicioSiepg" icono="arrow-left">Volver a SIEPG</x-tramite.enlace>
                @else
                    <form method="POST" action="{{ route('salir') }}" class="m-0">@csrf<x-tramite.boton type="submit" color="light" icono="logout">Cerrar sesión</x-tramite.boton></form>
                @endif
            </div>
        </div>
    </main>
</body>

</html>
