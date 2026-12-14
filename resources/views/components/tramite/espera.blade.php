{{--
    Días hábiles que lleva un expediente en su paso actual (App\Services\Tramite\Espera), en una etiqueta:
    gris a tiempo, ámbar desde Espera::ALERTA días y rojo desde Espera::DEMORA. El ícono cambia con el nivel
    (reloj, alarma, alarma con exclamación), así el color nunca va solo.
    Uso: <x-tramite.espera :espera="$expediente->espera()" />  (con null, una raya: el expediente ya terminó)
--}}
@props(['espera'])
@if ($espera === null)
    <span {{ $attributes->merge(['class' => 'tramite-sub']) }}>—</span>
@else
    @php($tono = match ($espera->nivel()) { 'danger' => 'tono-rojo', 'warning' => 'tono-ambar', default => 'tono-gris' })
    <span {{ $attributes->merge(['class' => "tramite-chip {$tono} fs-8"]) }} title="{{ $espera->detalle() }}">
        <x-tramite.icon :name="$espera->icono()" />{{ $espera->texto() }}
    </span>
@endif
