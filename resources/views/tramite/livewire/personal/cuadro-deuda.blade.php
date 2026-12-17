{{--
    Cuadro de pagos por ciclo del formulario «Tiene deuda» (DetalleExpediente, App\Services\Tramite\CuadroDeuda):
    una fila por ciclo con lo que pagó y el saldo que le falta, como en el informe de verificación de pagos del Área
    contable. Al lado, de referencia, los pagos de enseñanza que el estudiante tiene en SIEPG ($pagosEnsenanza).
    Todos los campos son wire:model.defer: Livewire los envía con el botón que se pulse. El total lo suma Alpine
    (tramiteCuadro en tramite.js) mientras se escribe; con .lazy, la respuesta podía borrar el detalle recién escrito.
--}}
@php
    use App\Services\Tramite\CuadroDeuda;

    $total = CuadroDeuda::borrador($cuadro)->total();
    $validados = $pagosEnsenanza->where('pago_verificacion', 2);
@endphp
<div class="row g-6 mb-5" wire:key="cuadro-deuda">
    <div class="col-xl-8" x-data="tramiteCuadro" x-on:input="sumar">
        <div class="form-label fs-6 fw-semibold required mb-1" id="cuadro-titulo">Pagos por ciclo</div>
        <p class="text-gray-700 fs-7 mb-4">Como en el informe: qué pagó en cada ciclo y cuánto le falta. Las filas sin detalle ni saldo no salen en el informe.</p>

        <div class="tramite-cuadro" role="group" aria-labelledby="cuadro-titulo">
            <div class="tramite-cuadro-fila tramite-cuadro-cabecera" aria-hidden="true">
                <span>Ciclo</span>
                <span>Pagos registrados</span>
                <span>Saldo (S/)</span>
                <span></span>
            </div>
            @foreach ($cuadro as $i => $fila)
                @php($n = $i + 1)
                <div class="tramite-cuadro-fila" wire:key="cuadro-fila-{{ $i }}">
                    <div>
                        <x-tramite.input wire:model.defer="cuadro.{{ $i }}.ciclo" maxlength="{{ CuadroDeuda::LARGO_CICLO }}"
                            aria-label="Ciclo de la fila {{ $n }}" placeholder="Ej.: VII ciclo" />
                        @error("cuadro.{$i}.ciclo")
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>
                    <div>
                        <x-tramite.input wire:model.defer="cuadro.{{ $i }}.detalle" maxlength="{{ CuadroDeuda::LARGO_DETALLE }}"
                            aria-label="Pagos registrados en {{ $fila['ciclo'] ?: 'la fila ' . $n }}" placeholder="Ej.: 4 mensualidades pagadas" />
                        @error("cuadro.{$i}.detalle")
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>
                    <div>
                        <x-tramite.input wire:model.defer="cuadro.{{ $i }}.saldo" data-saldo inputmode="decimal" maxlength="12" class="text-end"
                            aria-label="Saldo pendiente de {{ $fila['ciclo'] ?: 'la fila ' . $n }}, en soles" placeholder="0.00" />
                        @error("cuadro.{$i}.saldo")
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="text-end">
                        <button type="button" class="btn btn-icon btn-sm btn-light btn-active-light-danger" wire:click="quitarFila({{ $i }})"
                            title="Quitar fila" aria-label="Quitar {{ $fila['ciclo'] ?: 'la fila ' . $n }}" @disabled(count($cuadro) === 1)>
                            <x-tramite.icon name="trash" class="fs-4" />
                        </button>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- is-invalid: para que tramite.js lleve la página hasta aquí si es el primer error --}}
        @error('cuadro')
            <div class="is-invalid text-danger fs-7 fw-semibold d-flex align-items-center gap-1 mt-3"><x-tramite.icon name="info-circle" />{{ $message }}</div>
        @enderror

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-4">
            @if (count($cuadro) < CuadroDeuda::MAXIMO_FILAS)
                <x-tramite.boton color="light" icono="plus" wire:click="agregarFila" cargando="Agregando...">Agregar fila</x-tramite.boton>
            @else
                <span class="fs-7 text-gray-700">Máximo {{ CuadroDeuda::MAXIMO_FILAS }} filas.</span>
            @endif
            <div class="fs-6 text-gray-900" aria-live="polite">
                Saldo pendiente: <strong x-ref="total">S/ {{ number_format($total, 2) }}</strong>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="tramite-cuadro-referencia">
            <div class="d-flex align-items-center gap-2 fw-bold text-gray-900 mb-1">
                <x-tramite.icon name="wallet" class="fs-4" />Pagos de enseñanza en SIEPG
            </div>
            @if ($pagosEnsenanza->isEmpty())
                <p class="fs-7 text-gray-700 mb-0">No tiene pagos de «Costo por Enseñanza» registrados en SIEPG.</p>
            @else
                <p class="fs-7 text-gray-700 mb-3">
                    {{ $validados->count() }} {{ $validados->count() === 1 ? 'validado' : 'validados' }} por
                    S/ {{ number_format((float) $validados->sum('pago_monto'), 2) }}. SIEPG no dice a qué ciclo corresponde cada uno.
                </p>
                <ul class="tramite-cuadro-pagos" tabindex="0" aria-label="Pagos de enseñanza en SIEPG">
                    @foreach ($pagosEnsenanza as $pago)
                        <li wire:key="pago-ensenanza-{{ $pago->id_pago }}">
                            <span>{{ \Illuminate\Support\Carbon::parse($pago->pago_fecha)->format('d/m/Y') }}</span>
                            <span class="fw-semibold">S/ {{ number_format((float) $pago->pago_monto, 2) }}</span>
                            @if ((int) $pago->pago_verificacion === 2)
                                <span class="tramite-chip fs-8 tono-verde"><x-tramite.icon name="check-circle" />Validado</span>
                            @else
                                <span class="tramite-chip fs-8 tono-naranja"><x-tramite.icon name="clock" />Sin validar</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>
