{{-- Crea su contraseña nueva (App\Http\Livewire\Tramite\Cuenta\ClaveNueva). $correo: el de la cuenta; null si el enlace ya no sirve. --}}
@php
    use App\Services\Tramite\RegistroDeCuenta;
@endphp
<div>
    @if ($correo === null)
        <div class="w-100" wire:key="vencido">
            <span class="registro-sello cerrado" aria-hidden="true"><x-tramite.icon name="clock-x" /></span>
            <h1 class="registro-titulo" tabindex="-1" data-registro-titulo>Este enlace ya no sirve</h1>
            <p class="registro-texto">Sirve durante 1 hora y se usa una sola vez. Pide otro y te llega en unos minutos.</p>
            <a href="{{ route('tramite.cuenta.olvide') }}" class="btn btn-primary btn-lg w-100 fw-semibold mt-2">Pedir otro enlace</a>
            <a href="{{ route('plataforma.login') }}" class="btn btn-light btn-lg w-100 fw-semibold mt-3"><x-tramite.icon name="arrow-left" />Volver a ingresar</a>
        </div>
    @else
        <form class="form w-100" novalidate autocomplete="off" wire:submit.prevent="guardar" wire:key="nueva">
            <h1 class="registro-titulo" tabindex="-1" data-registro-titulo>Crea tu contraseña nueva</h1>
            <p class="registro-texto">Para ingresar con <b>{{ $correo }}</b>. La anterior deja de servir.</p>
            {{-- Para que el navegador la guarde con su correo --}}
            <input type="email" class="d-none" autocomplete="username" value="{{ $correo }}" readonly tabindex="-1" aria-hidden="true">
            <x-tramite.cuenta.campo id="clave" etiqueta="Contraseña nueva" control="clave" wire:model.defer="clave" ayuda="De {{ RegistroDeCuenta::CLAVE[0] }} caracteres o más." />
            <x-acceso.boton accion="guardar" cargando="Guardando…" class="mt-2">Guardar contraseña</x-acceso.boton>
        </form>
    @endif
</div>
