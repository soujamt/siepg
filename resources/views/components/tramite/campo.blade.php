{{--
    Grupo de formulario: etiqueta, control, ayuda y mensaje de error de validación.

    Uso:
      <x-tramite.campo label="Observación" campo="observacion" :requerido="true" ayuda="Mínimo 10 caracteres">
          <x-tramite.input tipo="textarea" wire:model.defer="observacion" rows="3" />
      </x-tramite.campo>

    para: id del control, para que al tocar la etiqueta se enfoque y los lectores de pantalla la lean con él.
    Con una clase mb-* propia (class="mb-0") no se agrega el margen de siempre (mb-7).
--}}
@props(['label' => null, 'campo' => null, 'requerido' => false, 'ayuda' => null, 'para' => null])
<div {{ $attributes->merge(['class' => preg_match('/(^|\s)mb-/', (string) $attributes->get('class')) ? 'fv-row' : 'fv-row mb-7']) }}>
    @if ($label)
        <label class="form-label fs-6 fw-semibold {{ $requerido ? 'required' : '' }}" @if ($para) for="{{ $para }}" @endif>{{ $label }}</label>
    @endif
    {{ $slot }}
    @if ($campo)
        @error($campo)
            <div class="invalid-feedback d-flex align-items-center gap-1">
                <x-tramite.icon name="info-circle" class="fs-6" />{{ $message }}
            </div>
        @enderror
    @endif
    @if ($ayuda)
        <div class="form-text">{{ $ayuda }}</div>
    @endif
</div>
