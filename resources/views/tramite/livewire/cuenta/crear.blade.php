{{--
    El registro corto (App\Http\Livewire\Tramite\Cuenta\Crear): sus datos, su programa y su cuenta. Si su número ya tiene una, no sigue: le
    dice cómo ingresar.
--}}
@php
    $pasos = [1 => 'Tus datos', 'Tu programa', 'Tu cuenta'];
@endphp
<div>
    @if ($yaTiene)
        @include('tramite.livewire.cuenta.crear.ya-tiene')
    @else
        <form class="form w-100" novalidate autocomplete="off" wire:submit.prevent="{{ $paso === 3 ? 'crear' : 'continuar' }}" wire:key="paso-{{ $paso }}">
            <ol class="tramite-pasos mb-7" aria-label="Pasos del registro">
                @foreach ($pasos as $n => $nombre)
                    <li class="{{ $n < $paso ? 'hecho' : ($n === $paso ? 'actual' : 'pendiente') }}" @if ($n === $paso) aria-current="step" @endif>
                        <div class="tramite-paso-marca" aria-hidden="true">@if ($n < $paso)<x-tramite.signo tipo="exito" />@else{{ $n }}@endif</div>
                        <div class="tramite-paso-texto"><div class="tramite-paso-titulo"><span class="visually-hidden">Paso {{ $n }} de 3{{ $n < $paso ? ', hecho' : '' }}: </span>{{ $nombre }}</div></div>
                    </li>
                @endforeach
            </ol>

            @include('tramite.livewire.cuenta.crear.' . [1 => 'datos', 2 => 'programa', 3 => 'cuenta'][$paso])
        </form>
    @endif
</div>
