{{--
    Modal de Metronic para el módulo de trámites.

    Uso:
      <x-tramite.modal id="modalExpediente" titulo="Expediente" icono="folder" cargando="ver">
          ...contenido...
          <x-slot name="pie">
              <x-tramite.boton color="light" data-bs-dismiss="modal" :livewire="false">Cerrar</x-tramite.boton>
          </x-slot>
      </x-tramite.modal>

    Abrir al instante desde un botón: data-bs-toggle="modal" data-bs-target="#modalExpediente"
    (si a la vez hace wire:click, el modal se abre sin esperar y muestra la capa de carga hasta que lleguen los datos).
    Abrir o cerrar desde Livewire: $this->dispatchBrowserEvent('modal', ['id' => 'modalExpediente', 'accion' => 'cerrar']);

    Props:
      ancho     clase de ancho de Metronic (mw-650px por defecto, mw-900px, mw-1000px...)
      cargando  acción de Livewire que muestra la capa de carga sobre el contenido
      estatico  true para que no se cierre al hacer clic fuera o con Esc
--}}
@props([
    'id',
    'titulo',
    'icono' => null,
    'subtitulo' => null,
    'ancho' => 'mw-650px',
    'cargando' => null,
    'estatico' => false,
])
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-hidden="true" aria-labelledby="{{ $id }}_titulo"
    wire:ignore.self @if ($estatico) data-bs-backdrop="static" data-bs-keyboard="false" @endif
    {{ $attributes }}>
    <div class="modal-dialog modal-dialog-centered {{ $ancho }}">
        <div class="modal-content">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-3">
                    @if ($icono)
                        <span class="symbol symbol-40px">
                            <span class="symbol-label bg-light-primary">
                                <x-tramite.icon :name="$icono" class="fs-2 text-primary" />
                            </span>
                        </span>
                    @endif
                    <div class="d-flex flex-column">
                        <h2 class="fw-bold mb-0 fs-3" id="{{ $id }}_titulo">{{ $titulo }}</h2>
                        @if ($subtitulo)
                            <span class="text-muted fw-semibold fs-7">{{ $subtitulo }}</span>
                        @endif
                    </div>
                </div>
                <button type="button" class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal"
                    aria-label="Cerrar">
                    <x-tramite.icon name="cross" class="fs-1" />
                </button>
            </div>
            <div class="modal-body py-8 px-lg-10 position-relative">
                @if ($cargando)
                    <div class="tramite-capa-carga" wire:loading.flex wire:target="{{ $cargando }}">
                        <span class="spinner-border text-primary" role="status"></span>
                    </div>
                @endif
                {{ $slot }}
            </div>
            @isset($pie)
                <div class="modal-footer flex-end gap-2 py-5">
                    {{ $pie }}
                </div>
            @endisset
        </div>
    </div>
</div>
