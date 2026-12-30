{{--
    Botón del módulo, con su ícono y el estado de carga: mientras Livewire procesa la acción, el botón se deshabilita y gira,
    así no se envía dos veces.

    Uso:
      <x-tramite.boton icono="circle-check" wire:click="recibir">Recibir</x-tramite.boton>
      <x-tramite.boton icono="send" type="submit" target="guardar" cargando="Guardando…">Guardar</x-tramite.boton>
      <x-tramite.boton color="light" icono="x" :livewire="false" x-on:click="abierto = false">Cancelar</x-tramite.boton>

    Props:
      icono     el de Tabler (ver x-tramite.icon)
      al-final  el ícono va después del texto: por defecto, solo en «Continuar ›» (chevron-right)
      color     primary (lo que toca hacer), light (lo demás), danger (no se puede deshacer), light-danger, light-primary
      tamano    sm | lg
      target    acción de Livewire que activa la carga; por defecto, la del wire:click con sus parámetros,
                así abrir('anular') no gira cuando se pulsa abrir('observar')
      cargando  texto mientras carga
      livewire  false para botones que no dependen de Livewire
      alpine    expresión de Alpine que indica si está cargando, para formularios normales (p. ej. "enviando")
--}}
@props([
    'icono' => null,
    'alFinal' => null,
    'color' => 'primary',
    'tamano' => null,
    'type' => 'button',
    'target' => null,
    'cargando' => 'Un momento…',
    'livewire' => true,
    'alpine' => null,
])
@php
    if ($livewire && ! $target) {
        $accion = $attributes->wire('click')->value();
        $target = $accion ? trim($accion) : null;
    }
    $alFinal ??= $icono === 'chevron-right';
@endphp
<button type="{{ $type }}" {{ $attributes->class(['btn', "btn-{$color}", "btn-{$tamano}" => $tamano]) }}
    @if ($livewire) wire:loading.attr="disabled" wire:loading.class="cargando"
        @if ($target) wire:target="{{ $target }}" @endif @endif
    @if ($alpine) x-bind:disabled="{{ $alpine }}" x-bind:class="{ 'cargando': {{ $alpine }} }" @endif>
    <span class="btn-etiqueta">
        @if ($icono && ! $alFinal)
            <x-tramite.icon :name="$icono" />
        @endif
        <span>{{ $slot }}</span>
        @if ($alFinal)
            <x-tramite.icon :name="$icono" class="ti-fin" />
        @endif
    </span>
    <span class="btn-progreso">
        <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
        <span>{{ $cargando }}</span>
    </span>
</button>
