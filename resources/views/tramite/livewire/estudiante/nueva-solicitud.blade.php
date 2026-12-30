{{--
    Asistente de la nueva solicitud (App\Http\Livewire\Tramite\Estudiante\NuevaSolicitud): 1) la constancia; 2) el pago y los documentos;
    3) revisar y enviar. Los pasos de arriba dicen dónde está; abajo, Atrás, qué falta para seguir y Continuar.
--}}
@php
    $pasos = [
        ['Constancia', $tipo->corto ?? 'Elige una'],
        ['Requisitos', 'Pago y documentos'],
        ['Revisar y enviar', 'Confirma tu solicitud'],
    ];
    $sinPago = $paso === 2 && ! $pago;
@endphp
<div>
    @if ($noPuede)
        @include('tramite.livewire.estudiante.no-puede', ['porque' => $noPuede, 'regresa' => true])
    @else
        <div class="card">
            <div class="card-body p-6 p-lg-10">
                <ol class="tramite-pasos mb-8" aria-label="Pasos de la solicitud">
                    @foreach ($pasos as $i => [$titulo, $detalle])
                        <li class="{{ $i + 1 < $paso ? 'hecho' : ($i + 1 === $paso ? 'actual' : 'pendiente') }}" @if ($i + 1 === $paso) aria-current="step" @endif wire:key="marca-{{ $i }}-{{ $paso }}">
                            <div class="tramite-paso-marca" aria-hidden="true">@if ($i + 1 < $paso)<x-tramite.signo tipo="exito" />@else{{ $i + 1 }}@endif</div>
                            <div class="tramite-paso-texto"><div class="tramite-paso-titulo"><span class="visually-hidden">Paso {{ $i + 1 }} de 3{{ $i + 1 < $paso ? ', hecho' : '' }}: </span>{{ $titulo }}</div><div class="tramite-paso-quien">{{ $detalle }}</div></div>
                        </li>
                    @endforeach
                </ol>
                <div class="separator mb-8"></div>

                <div wire:key="paso-{{ $paso }}{{ $sinPago ? '-sin-pago' : '' }}">
                    @include('tramite.livewire.estudiante.nueva.'.($sinPago ? 'sin-pago' : [1 => 'constancia', 2 => 'requisitos', 3 => 'enviar'][$paso]))
                </div>

                <div class="separator my-8"></div>
                <div class="tramite-navegacion" wire:key="navegacion-{{ $paso }}">
                    @if ($paso === 1)
                        <x-tramite.enlace :href="route('tramite.estudiante.inicio')" tamano="lg">Cancelar</x-tramite.enlace>
                        @unless ($completo)
                            <span class="por-que">Elige una constancia para continuar.</span>
                        @endunless
                    @else
                        <x-tramite.boton color="light" tamano="lg" icono="chevron-left" wire:click="atras">Atrás</x-tramite.boton>
                    @endif
                    @if ($sinPago)
                        <span class="por-que">Para continuar necesitas el pago validado.</span>
                    @elseif ($paso === 2)
                        @if ($falta !== '')
                            <span class="por-que" x-data x-show="! $store.subidas.hay" wire:key="falta">Para continuar, {{ $falta }}.</span>
                        @endif
                        <span class="por-que" x-data x-show="$store.subidas.hay" x-text="$store.subidas.espera" style="display: none" wire:key="espera"></span>
                    @endif
                    @if ($paso === 3)
                        <x-tramite.boton tamano="lg" icono="send" wire:click="enviar" cargando="Enviando…">Enviar solicitud</x-tramite.boton>
                    @else
                        <fieldset class="tramite-si-termino" x-data x-bind:disabled="$store.subidas.hay" wire:key="continuar-{{ $paso }}">
                            <x-tramite.boton tamano="lg" icono="chevron-right" wire:click="continuar" :disabled="! $completo">Continuar</x-tramite.boton>
                        </fieldset>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
