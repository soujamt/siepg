{{-- Paso 3: el correo con el que ingresa y le llegan los avisos, su celular y una contraseña que elige. --}}
@php
    use App\Http\Livewire\Tramite\Cuenta\Crear;
    use App\Services\Tramite\RegistroDeCuenta;
@endphp
<h1 class="registro-titulo" tabindex="-1" data-registro-titulo>¿Cómo te avisamos?</h1>
<p class="registro-texto">Con este correo ingresas, y ahí te llegan los avisos de tu constancia.</p>

<x-tramite.cuenta.campo id="correo" etiqueta="Correo electrónico" type="email" inputmode="email" autocomplete="username" wire:model.defer="correo" maxlength="150">
    <x-slot name="remedio">
        @if ($errors->first('correo') === Crear::CORREO_USADO)
            <a href="{{ route('plataforma.login') }}" class="acceso-enlace">Ingresa con ella</a> o escribe otro.
        @endif
    </x-slot>
</x-tramite.cuenta.campo>
<x-tramite.cuenta.campo id="celular" etiqueta="Celular" type="tel" inputmode="tel" autocomplete="tel-national" wire:model.defer="celular" maxlength="20" />
<x-tramite.cuenta.campo id="clave" etiqueta="Contraseña" control="clave" wire:model.defer="clave" ayuda="La eliges tú, de {{ RegistroDeCuenta::CLAVE[0] }} caracteres o más." />

@if ($aviso)
    <x-acceso.aviso :aviso="['titulo' => 'Tu cuenta todavía no se creó', 'texto' => $aviso]" />
@endif
<div class="tramite-navegacion mt-2">
    <x-tramite.boton color="light" tamano="lg" icono="chevron-left" wire:click="atras">Atrás</x-tramite.boton>
    <x-tramite.boton type="submit" tamano="lg" target="crear" class="fw-semibold">Crear mi cuenta</x-tramite.boton>
</div>
<p class="registro-nota">Al crearla declaras que tus datos son verdaderos. La Escuela los usa para atender tus trámites.</p>
