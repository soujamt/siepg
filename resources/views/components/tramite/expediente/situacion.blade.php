{{--
    El estado del expediente, grande, a la derecha del título y, debajo, si te toca o quién lo tiene y cuánto lleva.
    Uso: <x-tramite.expediente.situacion :expediente="$expediente" :situacion="$situacion" />  (App\Services\Tramite\Situacion)
--}}
@props(['expediente', 'situacion'])
<div {{ $attributes->class(['tramite-estado']) }}>
    <x-tramite.estado :estado="$expediente->estado" :texto="$situacion->estado" />
    <span class="detalle cifra">{{ $situacion->antes }}@if ($situacion->dias) · <b>{{ $situacion->dias }}</b>{{ $situacion->despues }}@endif</span>
</div>
