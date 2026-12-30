{{-- Contabilidad: ya le informó una deuda y espera que pague. Si registró un pago en Mis pagos, se ve aquí aunque todavía no avise. --}}
@php
    use App\Enums\Tramite\AccionMovimiento;

    $informado = $expediente->movimientos->where('accion', AccionMovimiento::ConDeuda)->last();
    $nuevos = $informado ? $pagos->registradosDesde($informado->created_at) : collect();
@endphp
<x-tramite.alerta tono="neutro" icono="hourglass-high" :titulo="'Espera que ' . $corto . ' pague su saldo'"
    texto="Todavía no avisa que pagó. Cuando lo haga, vuelve a tu pestaña «Por revisar»." wire:key="{{ $clave }}">
    <x-slot name="cuerpo">
        <dl class="tramite-respuesta">
            <div>
                <dt>Le informaste · <x-tramite.fecha :de="$informado?->created_at" /></dt>
                @include('tramite.livewire.personal.lo-que-debia')
            </div>
            <div>
                <dt>Registró después en Mis pagos</dt>
                @forelse ($nuevos as $pago)
                    @include('tramite.livewire.personal.pago-registrado', ['comoDocumento' => false])
                @empty
                    <dd>Nada todavía</dd>
                @endforelse
            </div>
        </dl>
    </x-slot>
    <x-slot name="queda">Si ya validaste su pago, no hace falta que te avise.</x-slot>
    <x-slot name="acciones">
        <x-tramite.boton color="light-primary" icono="circle-check" wire:click="abrir('sin-deuda')">Ya pagó: sin deuda</x-tramite.boton>
    </x-slot>
</x-tramite.alerta>
