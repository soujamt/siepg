{{--
    Input o textarea del módulo de trámites; se marca en rojo si su campo tiene error de validación.
    Usar wire:model.defer en formularios para no enviar una petición por cada tecla.

    Uso:
      <x-tramite.input wire:model.defer="correo" type="email" placeholder="correo@unu.edu.pe" />
      <x-tramite.input tipo="textarea" wire:model.defer="observacion" rows="3" />
--}}
@props(['tipo' => 'input', 'campo' => null])
@php
    $campo = $campo ?? ($attributes->wire('model')->value() ?: $attributes->get('name'));
    $clases = ['form-control form-control-solid', 'is-invalid' => $campo && $errors->has($campo)];
@endphp
@if ($tipo === 'textarea')
    <textarea {{ $attributes->class($clases) }}></textarea>
@else
    <input {{ $attributes->merge(['type' => 'text'])->class($clases) }} />
@endif
