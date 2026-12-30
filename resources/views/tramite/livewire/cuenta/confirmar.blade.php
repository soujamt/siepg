{{--
    Escribe el código que le llegó (App\Http\Livewire\Tramite\Cuenta\Confirmar) o corrige su correo. Usa $destino, el correo al que se envió.
--}}
@php
    use App\Http\Livewire\Tramite\Cuenta\Crear;
    use Illuminate\Support\HtmlString;
@endphp
<div>
    @if ($corrige)
        <form class="form w-100" novalidate autocomplete="off" wire:submit.prevent="guardarCorreo" wire:key="corrige">
            <h1 class="registro-titulo" tabindex="-1" data-registro-titulo>Corrige tu correo</h1>
            <p class="registro-texto">Lo demás que escribiste queda igual.</p>
            <x-tramite.cuenta.campo id="correo" etiqueta="Correo electrónico" type="email" inputmode="email" autocomplete="username" wire:model.defer="correo" maxlength="150"
                :ayuda="new HtmlString('Antes escribiste <b>' . e($destino) . '</b>. Ese código ya no sirve: te enviamos otro.')">
                <x-slot name="remedio">
                    @if ($errors->first('correo') === Crear::CORREO_USADO)
                        <a href="{{ route('plataforma.login') }}" class="acceso-enlace">Ingresa con ella</a> o escribe otro.
                    @endif
                </x-slot>
            </x-tramite.cuenta.campo>
            @if ($envio && $envio['tono'] === 'peligro')
                <x-acceso.aviso :aviso="['titulo' => 'No enviamos el código', 'texto' => $envio['texto']]" />
            @endif
            <x-acceso.boton accion="guardarCorreo" cargando="Enviando…" class="mt-2">Enviar el código</x-acceso.boton>
            <button type="button" class="btn btn-light btn-lg w-100 fw-semibold mt-3" wire:click="corregir(false)"><x-tramite.icon name="arrow-left" />Volver</button>
        </form>
    @else
        <form class="form w-100" novalidate autocomplete="off" wire:submit.prevent="confirmar" wire:key="escribe-codigo">
            <span class="registro-sello" aria-hidden="true"><x-tramite.icon :name="$vuelve ? 'mail-exclamation' : 'mail-opened'" /></span>
            <h1 class="registro-titulo" tabindex="-1" data-registro-titulo>{{ $vuelve ? 'Te falta confirmar tu correo' : 'Confirma tu correo' }}</h1>
            <p class="registro-texto">{{ $vuelve ? 'Tu cuenta está casi lista. Escribe el código nuevo que enviamos a' : 'Escribe el código de 6 números que enviamos a' }} <b>{{ $destino }}</b>.</p>
            <x-tramite.cuenta.campo id="codigo" etiqueta="Código" class="registro-codigo" wire:model.defer="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="12" data-registro-codigo />
            <x-acceso.boton accion="confirmar" cargando="Un momento…" class="mt-2">Confirmar e ingresar</x-acceso.boton>
            <div class="registro-pie">
                @if ($envio)
                    <p class="registro-envio {{ $envio['tono'] }}" role="{{ $envio['tono'] === 'exito' ? 'status' : 'alert' }}"><x-tramite.icon :name="$envio['tono'] === 'exito' ? 'mail-check' : 'clock'" />{{ $envio['texto'] }}</p>
                @endif
                <p>¿No te llegó? <button type="button" class="acceso-enlace" wire:click="otraVez" wire:loading.attr="disabled" wire:target="otraVez">Enviarlo otra vez</button></p>
                <p>¿Está mal escrito? <button type="button" class="acceso-enlace" wire:click="corregir(true)">Corregir mi correo</button></p>
            </div>
        </form>
    @endif
</div>
