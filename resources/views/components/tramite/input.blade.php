{{--
    Input o textarea del módulo; se marca en rojo si su campo tiene error de validación.
    Usar wire:model.defer en formularios para no enviar una petición por cada tecla.

    Uso:
      <x-tramite.input wire:model.defer="correo" type="email" />
      <x-tramite.input tipo="textarea" wire:model.defer="observacion" rows="3" />
--}}
@props(['tipo' => 'input', 'campo' => null])
@php
    $campo = $campo ?? ($attributes->wire('model')->value() ?: $attributes->get('name'));
    $mal = $campo && $errors->has($campo);
    $clases = ['form-control', 'is-invalid' => $mal];
    $accesible = $mal ? ['aria-invalid' => 'true', 'aria-describedby' => trim($attributes->get('aria-describedby').' '.Str::slug($campo).'-error')] : [];
@endphp
@if ($tipo === 'textarea')
    <textarea {{ $attributes->except($mal ? 'aria-describedby' : [])->class($clases)->merge($accesible) }}></textarea>
@else
    <input {{ $attributes->except($mal ? 'aria-describedby' : [])->merge(['type' => 'text'] + $accesible)->class($clases) }} />
@endif
