{{--
    Un campo del registro: su nombre, el control y, debajo, la ayuda o lo que tiene mal.

    Uso:
      <x-tramite.cuenta.campo id="nombres" etiqueta="Nombres" wire:model.defer="nombres" />
      <x-tramite.cuenta.campo id="programa" etiqueta="Programa" control="select" wire:model.defer="programa"> <option>…</option> </x-tramite.cuenta.campo>
      <x-tramite.cuenta.campo id="clave" etiqueta="Contraseña" control="clave" wire:model.defer="clave" ayuda="La eliges tú." />

    campo       nombre del error; por defecto, el del wire:model
    ayuda       texto (HtmlString si lleva negrita); si el campo tiene un error, se ve el error en su lugar
    Ranuras: enlace (a la altura del nombre del campo) y remedio (después del error: cómo salir de ahí)
--}}
@props(['id', 'etiqueta', 'control' => 'input', 'campo' => null, 'opcional' => false, 'ayuda' => null, 'enlace' => null, 'remedio' => null])
@php
    $campo ??= $attributes->wire('model')->value() ?: $id;
    $error = $errors->first($campo);
    $debajo = $error ? "{$id}-error" : ($ayuda ? "{$id}-ayuda" : null);
    $atributos = $attributes->merge(['id' => $id, 'aria-invalid' => $error ? 'true' : null, 'aria-describedby' => $debajo]);
@endphp
<div class="registro-campo" wire:key="campo-{{ $id }}-{{ $control }}">
    <div class="registro-etiqueta"><label for="{{ $id }}" class="form-label fs-6 fw-semibold text-gray-900">{{ $etiqueta }}@if ($opcional) <span class="text-gray-700 fw-normal">(opcional)</span>@endif</label>@if ($enlace)<span class="fs-7">{{ $enlace }}</span>@endif</div>
    @if ($control === 'select')
        <select {{ $atributos->class(['form-select form-select-lg', 'is-invalid' => $error]) }}>{{ $slot }}</select>
    @elseif ($control === 'clave')
        <x-acceso.clave :attributes="$atributos->merge(['autocomplete' => 'new-password'])" :id="$id" :error="(bool) $error" />
    @else
        <input {{ $atributos->merge(['type' => 'text', 'autocomplete' => 'off'])->class(['form-control form-control-lg', 'is-invalid' => $error]) }} />
    @endif
    @if ($error)
        <div class="invalid-feedback d-block" id="{{ $id }}-error" role="alert">{{ $error }} {{ $remedio }}</div>
    @elseif ($ayuda)
        <div class="form-text" id="{{ $id }}-ayuda">{{ $ayuda }}</div>
    @endif
</div>
