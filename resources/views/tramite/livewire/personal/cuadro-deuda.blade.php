{{--
    Cuadro de pagos por ciclo del formulario «Tiene deuda» (DetalleExpediente, App\Services\Tramite\CuadroDeuda): una fila por ciclo con
    lo que pagó y el saldo que le falta, como en el informe de verificación de pagos. Al lado, sus pagos de enseñanza en SIEPG ($pagos).
    Todos los campos son wire:model.defer: Livewire los envía con el botón que se pulse. El total lo suma Alpine (tramiteCuadro en
    tramite.js) mientras se escribe; con .lazy, la respuesta podía borrar el detalle recién escrito.
--}}
@php
    use App\Services\Tramite\CuadroDeuda;
    use App\Services\Tramite\PagosDeEnsenanza;

    $validados = $pagos->validados();
@endphp
<div class="row g-6 mb-6" wire:key="cuadro-deuda">
    <div class="col-xl-8" x-data="tramiteCuadro" x-on:input="sumar">
        <div class="tramite-cuadro" role="group" aria-label="Saldo por ciclo">
            <div class="tramite-cuadro-fila tramite-cuadro-cabecera" aria-hidden="true"><span>Ciclo</span><span>Pagos registrados</span><span class="text-end">Saldo (S/)</span><span></span></div>
            @foreach ($cuadro as $i => $fila)
                @php($cual = $fila['ciclo'] ?: 'la fila ' . ($i + 1))
                <div class="tramite-cuadro-fila" wire:key="cuadro-fila-{{ $i }}">
                    <x-tramite.input wire:model.defer="cuadro.{{ $i }}.ciclo" maxlength="{{ CuadroDeuda::LARGO_CICLO }}" aria-label="Ciclo de la fila {{ $i + 1 }}" placeholder="VII ciclo" />
                    <x-tramite.input wire:model.defer="cuadro.{{ $i }}.detalle" maxlength="{{ CuadroDeuda::LARGO_DETALLE }}" aria-label="Pagos registrados de {{ $cual }}" placeholder="Completo" />
                    <x-tramite.input wire:model.defer="cuadro.{{ $i }}.saldo" data-saldo inputmode="decimal" maxlength="12" class="text-end cifra" aria-label="Saldo de {{ $cual }}, en soles" placeholder="0.00" />
                    <button type="button" class="btn btn-icon btn-sm btn-light" wire:click="quitarFila({{ $i }})" wire:loading.attr="disabled" aria-label="Quitar {{ $cual }}" @disabled(count($cuadro) === 1)><x-tramite.icon name="trash" class="fs-4" /></button>
                </div>
                @foreach (['ciclo', 'detalle', 'saldo'] as $columna)
                    <x-tramite.error campo="cuadro.{{ $i }}.{{ $columna }}" wire:key="cuadro-error-{{ $i }}-{{ $columna }}" />
                @endforeach
            @endforeach
        </div>
        @error('cuadro')
            {{-- is-invalid: para que tramite.js lleve la página hasta aquí si es el primer error --}}
            <p class="tramite-doc-error is-invalid" role="alert" tabindex="-1"><x-tramite.icon name="alert-circle" /><span>{{ $message }}</span></p>
        @enderror
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-4">
            @if (count($cuadro) < CuadroDeuda::MAXIMO_FILAS)
                <x-tramite.boton color="light" tamano="sm" icono="plus" wire:click="agregarFila">Agregar fila</x-tramite.boton>
            @else
                <span class="fs-7 text-muted">Hasta {{ CuadroDeuda::MAXIMO_FILAS }} filas.</span>
            @endif
            <div class="fs-6 text-gray-900" role="status">Saldo pendiente: <b class="cifra" x-ref="total">{{ \App\Services\Tramite\Texto::soles(CuadroDeuda::borrador($cuadro)->total()) }}</b></div>
        </div>
        <p class="text-muted fs-7 mt-3 mb-0">Deja en blanco los ciclos completos: no salen en el informe.</p>
    </div>
    <div class="col-xl-4">
        <div class="tramite-recuadro suave">
            @if ($pagos->todos()->isEmpty())
                <h3 class="fs-6 fw-bold text-gray-900 mb-1">Sin pagos de enseñanza en SIEPG</h3>
                <p class="fs-7 text-gray-700 mb-0">No hay ninguno de «Costo por Enseñanza» a su nombre. Si pagó en el banco y no lo registró, revisa sus vouchers antes de decir cuánto debe.</p>
            @else
                <h3 class="fs-6 fw-bold text-gray-900 mb-1">Pagos de enseñanza validados</h3>
                <p class="fs-7 text-gray-700 mb-3">{{ $validados->isEmpty() ? 'Ninguno.' : PagosDeEnsenanza::resumen($validados) . '.' }} SIEPG no dice de qué ciclo es cada uno.</p>
                <x-tramite.pagos :pagos="$pagos->todos()" />
            @endif
        </div>
    </div>
</div>
