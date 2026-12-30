{{--
    Una página del módulo, de la barra de arriba hacia abajo: el encabezado (la banda blanca con el título grande, la
    descripción y, a la derecha, el estado o los botones) y el contenido sobre el gris.

    La usa el layout con las secciones de cada página. Un componente de Livewire que cambia su propio encabezado (las pestañas
    de una bandeja, el estado de un expediente) la pone como su elemento raíz y la página lo muestra en la sección «pantalla».

    Uso:
      <x-tramite.pagina titulo="Por atender" descripcion="…">
          <x-slot name="banda">…pestañas…</x-slot>
          …contenido…
      </x-tramite.pagina>

    volver   ['texto' => 'Expedientes', 'url' => '…']: el regreso, en el celular (en la PC está en la ruta de la barra)
    ilustra  la figura que recibe a quien entra por primera vez (x-tramite.ilustracion)
--}}
@props(['titulo', 'descripcion' => null, 'volver' => null, 'ilustra' => null])
@php($ilustra = $ilustra && \App\Services\Tramite\Ilustracion::de($ilustra) ? $ilustra : null)
<div {{ $attributes->class(['d-flex flex-column flex-column-fluid']) }}>
    <div id="kt_app_toolbar" @class(['app-toolbar tramite-encabezado', 'con-banda' => isset($banda), 'con-ilustra' => $ilustra])>
        <div id="kt_app_toolbar_container" class="app-container container-fluid">
            <div class="{{ $ilustra ? 'tramite-bienvenida' : 'd-flex flex-wrap align-items-start justify-content-between gap-4' }}">
                <div class="page-title min-w-0 tramite-cabecera">
                    @if ($volver)
                        <a href="{{ $volver['url'] }}" class="tramite-volver d-lg-none"><x-tramite.icon name="arrow-left" />{{ $volver['texto'] }}</a>
                    @endif
                    <h1 class="page-heading tramite-titulo">{{ $titulo }}</h1>
                    @if (filled($descripcion))
                        <p class="tramite-subtitulo mb-0">{{ $descripcion }}</p>
                    @endif
                </div>
                @if (isset($acciones) && filled(trim($acciones)))
                    <div class="tramite-cabecera-der">{{ $acciones }}</div>
                @endif
                @if ($ilustra)
                    <x-tramite.ilustracion :clave="$ilustra" />
                @endif
            </div>
            {{ $banda ?? '' }}
        </div>
    </div>
    <div id="kt_app_content" class="app-content flex-column-fluid">
        <div id="kt_app_content_container" class="app-container container-fluid">
            {{ $slot }}
        </div>
    </div>
</div>
