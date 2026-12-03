{{--
    Select2 de Metronic para el módulo de trámites. Todos los select del módulo usan este componente.

    Con Livewire (usa $wire.entangle, sin peticiones extra con .defer):
      <x-tramite.select wire:model.defer="id_tipo" placeholder="Elige el tipo">
          @foreach ($tipos as $tipo) <option value="{{ $tipo->id }}">{{ $tipo->nombre }}</option> @endforeach
      </x-tramite.select>

    Con Alpine (filtros que se resuelven en el navegador, sin ir al servidor):
      <x-tramite.select x-model="tipo" :limpiar="true">...</x-tramite.select>

    Props:
      placeholder  texto cuando no hay selección
      buscar       muestra el buscador de select2 (por defecto, solo con más de 8 opciones)
      limpiar      muestra la "x" para quitar la selección
      campo        nombre del error de validación; por defecto, el del wire:model
      tamano       sm para el select pequeño (p. ej. filas por página)

    Livewire no vuelve a dibujar el select (wire:ignore). Si las opciones cambian, cambia el wire:key del componente.
--}}
@props([
    'placeholder' => 'Selecciona una opción',
    'buscar' => null,
    'limpiar' => false,
    'campo' => null,
    'tamano' => null,
])
@php
    $model = $attributes->wire('model');
    $propiedad = $model->value();
    $valor = $propiedad
        ? "\$wire.entangle('" . $propiedad . "')" . ($model->hasModifier('defer') ? '.defer' : '')
        : 'null';
    $campo = $campo ?? $propiedad;
    $alpineModel = $attributes->get('x-model');
    $eventos = $attributes->whereStartsWith('x-on:');
    $buscar = $buscar ?? substr_count((string) $slot, '<option') > 8;
@endphp
<div {{ $attributes->only(['wire:key', 'class'])->class(['tramite-select', 'es-invalido' => $campo && $errors->has($campo)]) }}>
    <div wire:ignore
        x-data="tramiteSelect({ valor: {{ $valor }}, placeholder: @js($placeholder), buscar: @js((bool) $buscar), limpiar: @js((bool) $limpiar) })"
        @if ($alpineModel) x-modelable="valor" x-model="{{ $alpineModel }}" @endif {{ $eventos }}>
        <select x-ref="select"
            {{ $attributes->whereDoesntStartWith('wire:model')->whereDoesntStartWith('x-on:')->except(['x-model', 'wire:key', 'class'])->merge(['class' => 'form-select form-select-solid' . ($tamano ? ' form-select-' . $tamano : '')]) }}
            data-placeholder="{{ $placeholder }}">
            @if (!$attributes->has('multiple'))
                <option></option>
            @endif
            {{ $slot }}
        </select>
    </div>
</div>
