{{--
    Cuánto lleva un expediente en su paso, en días hábiles (App\Services\Tramite\Espera). Desde Espera::ALERTA días lleva el reloj
    ámbar. Uso: <x-tramite.espera :espera="$expediente->espera()" />  (null: ya terminó)
--}}
@props(['espera'])
@if ($espera === null)
    <span class="text-muted">—</span>
@elseif ($espera->tarde())
    <x-tramite.badge tono="warning" icono="clock" class="fw-semibold">{{ $espera->texto() }}</x-tramite.badge>
@else
    <span class="text-gray-800 cifra">{{ $espera->texto() }}</span>
@endif
