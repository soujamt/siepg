{{-- Pide el enlace para crear otra contraseña (App\Http\Livewire\Tramite\Cuenta\Olvide). Nunca dice si el correo tiene cuenta. --}}
@php
    use App\Services\Tramite\Contacto;
@endphp
<div>
    @if ($enviado !== '')
        <div class="w-100" wire:key="enviado">
            <span class="registro-sello" aria-hidden="true"><x-tramite.icon name="mail-forward" /></span>
            <h1 class="registro-titulo" tabindex="-1" data-registro-titulo>Revisa tu correo</h1>
            <p class="registro-texto">Si hay una cuenta con <b>{{ $enviado }}</b>, te llegará un enlace en unos minutos. Sirve durante 1 hora.</p>
            <a href="{{ route('plataforma.login') }}" class="btn btn-light btn-lg w-100 fw-semibold mt-3"><x-tramite.icon name="arrow-left" />Volver a ingresar</a>
            <div class="registro-pie">
                @if ($aviso)
                    <p class="registro-envio peligro" role="alert"><x-tramite.icon name="clock" />{{ $aviso }}</p>
                @elseif ($repetido)
                    <p class="registro-envio exito" role="status"><x-tramite.icon name="mail-check" />Listo: si hay una cuenta con ese correo, el enlace va en camino.</p>
                @endif
                <p>¿No te llegó? Mira en correo no deseado o <button type="button" class="acceso-enlace" wire:click="enviar" wire:loading.attr="disabled" wire:target="enviar">envíalo otra vez</button></p>
                <p>¿Te registraste con otro correo? <button type="button" class="acceso-enlace" wire:click="otroCorreo">Prueba con ese</button></p>
            </div>
        </div>
    @else
        <form class="form w-100" novalidate autocomplete="off" wire:submit.prevent="enviar" wire:key="pedir">
            <h1 class="registro-titulo" tabindex="-1" data-registro-titulo>¿Olvidaste tu contraseña?</h1>
            <p class="registro-texto">Escribe el correo con el que ingresas y te enviamos un enlace para crear otra.</p>
            <x-tramite.cuenta.campo id="correo" etiqueta="Correo electrónico" type="email" inputmode="email" autocomplete="username" wire:model.defer="correo" maxlength="150" />
            @if ($aviso)
                <x-acceso.aviso :aviso="['titulo' => 'No enviamos el enlace', 'texto' => $aviso]" />
            @endif
            <x-acceso.boton accion="enviar" cargando="Enviando…" class="mt-2">Enviar el enlace</x-acceso.boton>
            <a href="{{ route('plataforma.login') }}" class="btn btn-light btn-lg w-100 fw-semibold mt-3"><x-tramite.icon name="arrow-left" />Volver</a>
            <p class="registro-nota">¿No recuerdas tu correo? Escribe a <span class="text-nowrap"><a href="mailto:{{ Contacto::MESA_DE_PARTES }}" class="acceso-enlace">{{ Contacto::MESA_DE_PARTES }}</a>.</span></p>
        </form>
    @endif
</div>
