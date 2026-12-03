{{--
    Grupo de formulario: etiqueta, control, ayuda y mensaje de error de validación.

    Uso:
      <x-tramite.campo label="Observación" campo="observacion" :requerido="true" ayuda="Mínimo 10 caracteres">
          <x-tramite.input tipo="textarea" wire:model.defer="observacion" rows="3" />
      </x-tramite.campo>
--}}
@props(['label' => null, 'campo' => null, 'requerido' => false, 'ayuda' => null])
<div {{ $attributes->merge(['class' => 'fv-row mb-7']) }}>
    @if ($label)
        <label class="form-label fs-6 fw-semibold {{ $requerido ? 'required' : '' }}">{{ $label }}</label>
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
