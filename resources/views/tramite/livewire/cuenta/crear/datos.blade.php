{{-- Paso 1: sus datos, como están en su documento, porque así salen en la constancia. --}}
@php
    use App\Services\Tramite\Identidad;
@endphp
<h1 class="registro-titulo" tabindex="-1" data-registro-titulo>Crea tu cuenta</h1>
<p class="registro-texto">Escribe tus datos como están en tu {{ $carne ? 'carné' : 'DNI' }}: así saldrán en tu constancia.</p>

<x-tramite.cuenta.campo id="numero" :etiqueta="$carne ? 'Carné de extranjería' : 'DNI'" wire:model.defer="numero" inputmode="numeric" maxlength="20"
    :ayuda="$carne ? 'Los 9 números, con los ceros del comienzo.' : null">
    <x-slot name="enlace">
        <button type="button" class="acceso-enlace" wire:click="conDocumento({{ $carne ? Identidad::DNI : Identidad::CARNE }})">{{ $carne ? 'Tengo DNI' : 'Tengo carné de extranjería' }}</button>
    </x-slot>
</x-tramite.cuenta.campo>

@if ($unApellido)
    <div class="registro-junto" wire:key="un-apellido">
        <x-tramite.cuenta.campo id="paterno" etiqueta="Apellido" wire:model.defer="paterno" maxlength="100" />
        <x-tramite.casilla wire:model="unApellido">Solo tengo un apellido</x-tramite.casilla>
    </div>
@else
    <div class="registro-dos" wire:key="dos-apellidos">
        <x-tramite.cuenta.campo id="paterno" etiqueta="Apellido paterno" wire:model.defer="paterno" maxlength="100" />
        <x-tramite.cuenta.campo id="materno" etiqueta="Apellido materno" wire:model.defer="materno" maxlength="100">
            <x-slot name="remedio">
                @if ($materno === '')
                    <button type="button" class="acceso-enlace" wire:click="soloUnApellido">Solo tengo un apellido</button>
                @endif
            </x-slot>
        </x-tramite.cuenta.campo>
    </div>
@endif

<x-tramite.cuenta.campo id="nombres" etiqueta="Nombres" wire:model.defer="nombres" maxlength="100" />

<fieldset class="registro-campo" aria-describedby="{{ $errors->has('sexo') ? 'sexo-error ' : '' }}sexo-ayuda">
    <legend class="form-label fs-6 fw-semibold text-gray-900 mb-0">Sexo</legend>
    <div class="registro-opciones" @error('sexo') data-registro-mal @enderror>
        <x-tramite.casilla type="radio" name="sexo" value="2" wire:model.defer="sexo">Femenino</x-tramite.casilla>
        <x-tramite.casilla type="radio" name="sexo" value="1" wire:model.defer="sexo">Masculino</x-tramite.casilla>
    </div>
    @error('sexo')
        <div class="invalid-feedback d-block" id="sexo-error" role="alert">{{ $message }}</div>
    @enderror
    <div class="form-text" id="sexo-ayuda">Tu constancia dirá «la Sra.» o «el Sr.».</div>
</fieldset>

@if ($aviso)
    <x-acceso.aviso :aviso="['titulo' => 'No pudimos continuar', 'texto' => $aviso]" />
@endif
<x-acceso.boton accion="continuar" cargando="Un momento…" class="mt-2">Continuar</x-acceso.boton>
<div class="registro-pie"><p>¿Ya tienes cuenta? <a href="{{ route('plataforma.login') }}" class="acceso-enlace">Ingresa</a></p></div>
