{{--
    Todo lo que pasó con el expediente, de lo último a lo primero: qué oficina, qué hizo y quién (App\Services\Tramite\Historial).
    Uso: <x-tramite.expediente.historial :expediente="$expediente" />  ·  estudiante: se le habla de tú y sin nombres del personal
--}}
@props(['expediente', 'estudiante' => false])
<x-tramite.tarjeta titulo="Historial" {{ $attributes }}>
    <ol class="tramite-linea">
        @foreach (\App\Services\Tramite\Historial::de($expediente, $estudiante) as $entrada)
            <li @class(['reciente' => $loop->first]) wire:key="movimiento-{{ $entrada['clave'] }}"><span class="punto"></span><x-tramite.fecha :de="$entrada['cuando']" />
                <p><b>{{ $entrada['quien'] }}</b> {{ $entrada['que'] }}@if (filled($entrada['cita'])) «{{ $entrada['cita'] }}»@endif</p>
                @if ($entrada['persona'])
                    <span class="persona">{{ $entrada['persona'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</x-tramite.tarjeta>
