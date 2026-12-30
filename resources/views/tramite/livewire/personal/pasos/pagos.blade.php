{{--
    Contabilidad: la pregunta de sus pagos, con lo que SIEPG sabe al lado (App\Services\Tramite\PagosDeEnsenanza). La evidencia va antes
    y ninguna de las dos respuestas pesa más que la otra. Si avisó que ya pagó una deuda: lo que debía y lo que registró después.
--}}
@php
    use App\Enums\Tramite\AccionMovimiento;
    use App\Services\Tramite\PagosDeEnsenanza;

    $aviso = $ultimo?->accion === AccionMovimiento::AvisarPago ? $ultimo : null;
    $informado = $aviso ? $expediente->movimientos->where('accion', AccionMovimiento::ConDeuda)->last() : null;
    $nuevos = $informado ? $pagos->registradosDesde($informado->created_at) : collect();
    $validados = $pagos->validados();
@endphp
<x-tramite.alerta tono="turno" icono="receipt" wire:key="{{ $clave }}"
    :titulo="$aviso ? $corto . ' avisó que ya pagó: ¿le queda alguna deuda?' : '¿' . $corto . ' tiene deudas con la Escuela de Posgrado?'"
    :texto="($aviso ? 'Comprueba que su pago esté validado y que cubra lo que debía. ' : 'Esto es lo que tiene SIEPG. ') . 'Según lo que respondas, el sistema arma el informe de no adeudo o el de deuda.'">
    <x-slot name="cuerpo">
        <dl class="tramite-respuesta">
            @if ($aviso)
                <div>
                    <dt>Debía · <x-tramite.fecha :de="$informado?->created_at" /></dt>
                    @include('tramite.livewire.personal.lo-que-debia')
                    @include('tramite.livewire.personal.lista-de-pagos', ['titulo' => 'Ver ' . ($validados->count() === 1 ? 'su pago' : "sus {$validados->count()} pagos") . ' · ' . \App\Services\Tramite\Texto::soles($validados->sum('pago_monto')), 'clase' => 'mt-4'])
                </div>
                <div>
                    <dt>Avisó · <x-tramite.fecha :de="$aviso->created_at" /></dt>
                    <dd>{{ $aviso->datos['comentario'] ?? 'Avisó que ya pagó.' }}</dd>
                    @forelse ($nuevos as $pago)
                        @include('tramite.livewire.personal.pago-registrado', ['comoDocumento' => true])
                    @empty
                        <dd class="fs-7 text-muted fw-normal mt-3">Todavía no registra un pago nuevo en Mis pagos.</dd>
                    @endforelse
                </div>
            @else
                <div>
                    <dt>Ciclos en que se matriculó</dt>
                    <dd>{{ $pagos->matriculas() ?? 'SIEPG no tiene matrículas suyas.' }}</dd>
                </div>
                <div>
                    <dt>Pagos de enseñanza validados</dt>
                    <dd class="cifra">{{ $validados->isEmpty() ? 'Ninguno' : PagosDeEnsenanza::resumen($validados) }}</dd>
                    @include('tramite.livewire.personal.lista-de-pagos', ['titulo' => $pagos->todos()->count() === 1 ? 'Ver el pago' : "Ver los {$pagos->todos()->count()} pagos", 'clase' => 'mt-2', 'nuevos' => null])
                </div>
            @endif
        </dl>
    </x-slot>
    <x-slot name="acciones">
        <x-tramite.boton color="light-danger" icono="cash" wire:click="abrir('con-deuda')">Tiene deuda</x-tramite.boton>
        <x-tramite.boton color="light-primary" icono="circle-check" wire:click="abrir('sin-deuda')">No tiene deuda</x-tramite.boton>
    </x-slot>
</x-tramite.alerta>
