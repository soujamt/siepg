{{-- No le toca a quien mira: quién lo tiene y qué viene después; o cómo terminó. --}}
@php
    use App\Enums\Tramite\EstadoExpediente;
    use App\Services\Tramite\ResultadoPaso;
    use App\Services\Tramite\Situacion;
@endphp
@if ($estado === EstadoExpediente::Entregado)
    <x-tramite.alerta tono="exito" wire:key="{{ $clave }}" :titulo="'Se entregó la constancia N° ' . $expediente->constancia?->numero"
        :texto="'La recibió ' . ResultadoPaso::quienRecibio($expediente) . ' el ' . $expediente->entregado_at?->format('d/m/Y') . ' a las ' . $expediente->entregado_at?->format('H:i') . '. El expediente quedó terminado.'" />
@elseif ($expediente->seCerroSuCuenta())
    <x-tramite.alerta tono="cerrado" wire:key="{{ $clave }}" :titulo="($expediente->areaQueAnulo()?->oficina() ?? 'La Escuela') . ' cerró la cuenta de ' . $corto"
        texto="Con ella se anuló esta solicitud. Su pago sigue registrado en SIEPG, sin usar.">
        <x-slot name="cuerpo"><x-tramite.cita :quien="'Lo que se le escribió a ' . $corto" :cuando="$expediente->anulado_at">{{ $expediente->motivo_anulacion }}</x-tramite.cita></x-slot>
    </x-tramite.alerta>
@elseif ($estado === EstadoExpediente::Anulado)
    <x-tramite.alerta tono="cerrado" wire:key="{{ $clave }}" :titulo="($expediente->areaQueAnulo()?->oficina() ?? 'La Escuela') . ' anuló este expediente'"
        :texto="'Ya no sigue su ruta. Su pago quedó libre para otra ' . $tipo . '.'">
        <x-slot name="cuerpo"><x-tramite.cita :quien="'Lo que se le escribió a ' . $corto" :cuando="$expediente->anulado_at">{{ $expediente->motivo_anulacion }}</x-tramite.cita></x-slot>
    </x-tramite.alerta>
@else
    @php([$titulo, $texto] = Situacion::enOtrasManos($expediente, auth()->user()))
    <x-tramite.alerta tono="neutro" icono="hourglass-high" :titulo="$titulo" :texto="$texto" wire:key="{{ $clave }}">
        @if ($estado === EstadoExpediente::Observado && $pedido)
            <x-slot name="cuerpo">
                @if (filled($pedido->texto))
                    <x-tramite.cita :quien="$pedido->oficina()" :cuando="$pedido->cuando()">{{ $pedido->texto }}</x-tramite.cita>
                @endif
                @if ($pedido->fisico)
                    <ul class="tramite-lista {{ filled($pedido->texto) ? 'mt-5' : '' }}">
                        @foreach ($pedido->fisico as $documento)
                            <li><x-tramite.icon name="file-text" /><span>{{ $documento }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </x-slot>
        @endif
    </x-tramite.alerta>
@endif
