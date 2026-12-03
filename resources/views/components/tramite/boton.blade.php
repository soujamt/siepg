{{--
    Botón del módulo de trámites con ícono alineado y estado de carga.
    Mientras Livewire procesa la acción, el botón se deshabilita y muestra un spinner, así no se envía dos veces.

    Uso:
      <x-tramite.boton icono="check" wire:click="recibir(5)">Recibir</x-tramite.boton>
      <x-tramite.boton icono="send" type="submit" target="guardar" cargando="Guardando...">Guardar</x-tramite.boton>
      <x-tramite.boton color="light" data-bs-dismiss="modal" :livewire="false">Cancelar</x-tramite.boton>

    Props:
      icono     nombre del ícono de Boxicons Filled, sin "bx-" (ver x-tramite.icon)
      color     primary, light, danger, success, light-primary...
      tamano    sm | lg
      target    acción de Livewire que activa la carga; por defecto, la del wire:click con sus parámetros,
                así abrir('anular') no gira cuando se pulsa abrir('observar')
      cargando  texto mientras carga
      livewire  false para botones que no dependen de Livewire
      alpine    expresión de Alpine que indica si está cargando, para formularios normales (p. ej. "enviando")
--}}
@props([
    'icono' => null,
    'color' => 'primary',
    'tamano' => null,
    'type' => 'button',
    'target' => null,
    'cargando' => 'Procesando...',
    'livewire' => true,
    'alpine' => null,
])
@php
    if ($livewire && !$target) {
        $accion = $attributes->wire('click')->value();
        $target = $accion ? trim($accion) : null;
    }
    $clases = 'btn btn-' . $color . ($tamano ? ' btn-' . $tamano : '') . ' fw-semibold';
@endphp
<button type="{{ $type }}" {{ $attributes->merge(['class' => $clases]) }}
    @if ($livewire) wire:loading.attr="disabled" wire:loading.class="cargando"
        @if ($target) wire:target="{{ $target }}" @endif @endif
    @if ($alpine) x-bind:disabled="{{ $alpine }}" x-bind:class="{ 'cargando': {{ $alpine }} }" @endif>
    <span class="btn-etiqueta">
        @if ($icono)
            <x-tramite.icon :name="$icono" />
        @endif
        <span>{{ $slot }}</span>
    </span>
    <span class="btn-progreso">
        <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
        <span>{{ $cargando }}</span>
    </span>
</button>
