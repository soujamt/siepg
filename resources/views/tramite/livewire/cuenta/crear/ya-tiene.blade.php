{{--
    Su número ya está en SIEPG: con una cuenta, ingresa con ella o cambia su contraseña; sin cuenta, la Escuela se la activa.
    Usa $yaTiene: documento («DNI 41000008»), correo (oculto) e ingresa.
--}}
@php
    use App\Services\Tramite\Contacto;
@endphp
<div class="w-100" wire:key="ya-tiene">
    <span class="registro-sello" aria-hidden="true"><x-tramite.icon name="user-check" /></span>
    @if ($yaTiene['ingresa'])
        <h1 class="registro-titulo" tabindex="-1" data-registro-titulo>Ya tienes una cuenta</h1>
        <p class="registro-texto">El {{ $yaTiene['documento'] }} ya tiene una, con el correo <b class="text-nowrap">{{ $yaTiene['correo'] }}</b>. No hace falta crear otra.</p>
        <a href="{{ route('plataforma.login') }}" class="btn btn-primary btn-lg w-100 fw-semibold mt-2">Ingresar</a>
        <a href="{{ route('tramite.cuenta.olvide') }}" class="btn btn-light btn-lg w-100 fw-semibold mt-3"><x-tramite.icon name="key" />Olvidé mi contraseña</a>
    @else
        <h1 class="registro-titulo" tabindex="-1" data-registro-titulo>Ya figuras en la Escuela</h1>
        <p class="registro-texto">El {{ $yaTiene['documento'] }} está en sus registros, pero sin una cuenta para ingresar. Escribe a <a href="mailto:{{ Contacto::MESA_DE_PARTES }}" class="acceso-enlace text-nowrap">{{ Contacto::MESA_DE_PARTES }}</a> y te la activan.</p>
        <a href="{{ route('plataforma.login') }}" class="btn btn-light btn-lg w-100 fw-semibold mt-3"><x-tramite.icon name="arrow-left" />Volver al ingreso</a>
    @endif
    <div class="registro-pie"><p>¿Lo escribiste mal? <button type="button" class="acceso-enlace" wire:click="corregirNumero">Corregir el número</button></p></div>
    @if ($yaTiene['ingresa'])
        <p class="registro-nota">¿No reconoces ese correo o no la creaste tú? Escribe a <span class="text-nowrap"><a href="mailto:{{ Contacto::MESA_DE_PARTES }}" class="acceso-enlace">{{ Contacto::MESA_DE_PARTES }}</a>.</span></p>
    @endif
</div>
