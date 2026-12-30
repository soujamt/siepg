{{-- Contabilidad encontró un saldo: cuánto y de qué ciclos, y qué hacer para seguir. --}}
@php
    use App\Services\Tramite\Contacto;
    use App\Services\Tramite\Saldo;
    use App\Services\Tramite\Texto;

    $saldo = Saldo::de($expediente);
@endphp
<x-tramite.alerta :tono="$ahora->tono" :titulo="$ahora->titulo" :texto="$ahora->texto" class="grande" wire:key="{{ $clave }}">
    <x-slot name="cuerpo">
        <div class="tramite-alerta-columnas">
            <div>
                <h3 class="tramite-alerta-sub">Tu saldo</h3>
                <table class="table table-row-dashed fs-6 gy-2 mb-0 tramite-datos tramite-saldo">
                    <tbody>
                        @foreach ($saldo->ciclos as $fila)
                            <tr><th scope="row">{{ $fila['ciclo'] }}@if (filled($fila['detalle'] ?? null))<div class="tramite-aclara fw-normal">{{ $fila['detalle'] }}</div>@endif</th><td class="text-end cifra">{{ Texto::soles($fila['saldo']) }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><th scope="row">Total</th><td class="text-end cifra">{{ $saldo->monto('Pregúntalo a Contabilidad') }}</td></tr></tfoot>
                </table>
            </div>
            <div>
                <h3 class="tramite-alerta-sub">Qué hacer</h3>
                <ol class="tramite-que-hacer">
                    <li>Paga el saldo en el banco.</li>
                    <li>Registra el pago en Mis pagos.</li>
                    <li>Cuando Contabilidad lo valide, avísale aquí: tu constancia sigue donde se quedó.</li>
                </ol>
            </div>
        </div>
    </x-slot>
    <x-slot name="queda">¿Ya pagaste y no figura? Envía tu comprobante a <a href="mailto:{{ Contacto::CONTABILIDAD }}">{{ Contacto::CONTABILIDAD }}</a>.</x-slot>
    <x-slot name="pie">
        <x-tramite.boton color="light" icono="send" wire:click="abrir('pague')">Ya pagué: avisar a Contabilidad</x-tramite.boton>
        <x-tramite.enlace :href="route('plataforma.pago')" icono="credit-card" color="danger">Ir a Mis pagos</x-tramite.enlace>
    </x-slot>
</x-tramite.alerta>
