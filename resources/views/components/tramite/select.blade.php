{{--
    Lista desplegable del módulo: la del navegador, con la forma de los demás campos. Se maneja igual con el teclado, con el
    mouse y en el celular.

    Uso:
      <x-tramite.select wire:model="tipo" vacio="Todas las constancias" aria-label="Tipo de constancia">
          @foreach ($tipos as $tipo) <option value="{{ $tipo->id }}">{{ $tipo->nombre }}</option> @endforeach
      </x-tramite.select>

    vacio  texto de la opción sin valor; sin él, no la hay
    campo  nombre del error de validación; por defecto, el del wire:model
--}}
@props(['vacio' => null, 'campo' => null])
@php
    $campo = $campo ?? ($attributes->wire('model')->value() ?: $attributes->get('name'));
    $mal = $campo && $errors->has($campo);
    $accesible = $mal ? ['aria-invalid' => 'true', 'aria-describedby' => trim($attributes->get('aria-describedby').' '.Str::slug($campo).'-error')] : [];
@endphp
<select {{ $attributes->except($mal ? 'aria-describedby' : [])->class(['form-select', 'is-invalid' => $mal])->merge($accesible) }}>
    @if ($vacio !== null)
        <option value="">{{ $vacio }}</option>
    @endif
    {{ $slot }}
</select>
