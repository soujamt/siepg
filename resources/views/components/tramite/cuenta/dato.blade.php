{{--
    Un dato de una cuenta nueva que Secretaría corrige con el récord (livewire/personal/pasos/form-corregir-datos): el campo y, debajo, lo que
    había escrito la persona, que se ve en cuanto el campo dice otra cosa (tramite-expediente.js).

    Uso:
      <x-tramite.cuenta.dato class="col-sm-6" id="materno" etiqueta="Apellido materno" :ahora="$cuenta['materno']" :escribio="$escribio['materno']" />
      <x-tramite.cuenta.dato class="col-sm-4" id="ingreso" etiqueta="Ingresó en" …> <option>…</option> </x-tramite.cuenta.dato>

    escribio  lo que puso; vacío, si lo dejó en blanco. En una lista, el valor de su opción; y decia, cómo se lee
    ayuda     en lugar de «Lo dejó en blanco.», cuando hay algo más que decir
--}}
@props(['id', 'etiqueta', 'ahora', 'escribio', 'decia' => null, 'ayuda' => null])
@php
    $lista = $slot->isNotEmpty();
    $enBlanco = $escribio === '';
    $ayuda ??= $enBlanco ? 'Lo dejó en blanco.' : ($lista ? 'Eligió' : 'Escribió') . ' «' . ($decia ?? $escribio) . '».';
    $propios = ['id' => "dato-{$id}", 'wire:model.defer' => "cuenta.{$id}", 'aria-describedby' => "dato-{$id}-ayuda"] + ($enBlanco ? [] : ['data-escribio' => $escribio]);
@endphp
<div class="{{ $attributes->get('class') }}" wire:key="corrige-{{ $id }}">
    <label class="form-label fs-6 fw-semibold text-gray-900" for="dato-{{ $id }}">{{ $etiqueta }}</label>
    @if ($lista)
        <x-tramite.select :attributes="$attributes->except('class')->merge($propios)">{{ $slot }}</x-tramite.select>
    @else
        <x-tramite.input :attributes="$attributes->except('class')->merge($propios + ['autocomplete' => 'off'])" />
    @endif
    <x-tramite.error campo="cuenta.{{ $id }}" />
    <div class="form-text" id="dato-{{ $id }}-ayuda" @if (! $enBlanco && $ahora === $escribio) hidden @endif>{{ $ayuda }}</div>
</div>
