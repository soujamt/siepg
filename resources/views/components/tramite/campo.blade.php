{{--
    Un campo de un formulario: su etiqueta, el control, la ayuda y el error de validación.

    Uso:
      <x-tramite.campo label="Qué falta o qué está mal" campo="observacion" para="observacion" requerido ayuda="Escríbelo como en ventanilla.">
          <x-tramite.input tipo="textarea" id="observacion" wire:model.defer="observacion" rows="3" />
      </x-tramite.campo>

    para: id del control, para que al tocar la etiqueta se enfoque y los lectores de pantalla la lean con él.
    opcional: lo dice junto a la etiqueta. Con una clase mb-* propia (class="mb-0") no se agrega el margen de siempre.
--}}
@props(['label' => null, 'campo' => null, 'requerido' => false, 'opcional' => false, 'ayuda' => null, 'para' => null])
<div {{ $attributes->class(['mb-5' => ! preg_match('/(^|\s)mb-/', (string) $attributes->get('class'))]) }}>
    @if ($label)
        <label @class(['form-label fs-6 fw-semibold text-gray-900', 'required' => $requerido]) @if ($para) for="{{ $para }}" @endif>{{ $label }}@if ($opcional) <span class="text-muted fw-normal">(opcional)</span>@endif</label>
    @endif
    {{ $slot }}
    @if ($campo)
        <x-tramite.error :campo="$campo" />
    @endif
    @if ($ayuda)
        <div class="text-muted fs-7 mt-2" @if ($para) id="{{ $para }}-ayuda" @endif>{{ $ayuda }}</div>
    @endif
</div>
