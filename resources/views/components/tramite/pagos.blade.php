{{--
    Los pagos de enseñanza de un estudiante, del más reciente al más antiguo (App\Services\Tramite\PagosDeEnsenanza). Uno que Contabilidad
    todavía no valida lo dice. nuevos: los que registró después de que se le informó una deuda, que se señalan.
--}}
@props(['pagos', 'nuevos' => null])
<ul {{ $attributes->class(['tramite-pagos con-tope fs-7']) }} tabindex="0" aria-label="Pagos de enseñanza">
    @foreach ($pagos as $pago)
        @php($nuevo = $nuevos?->contains('id_pago', $pago->id_pago) ?? false)
        <li @class(['nuevo' => $nuevo]) wire:key="pago-{{ $pago->id_pago }}">
            <span class="{{ $nuevo ? 'text-gray-900 fw-semibold' : 'text-gray-800' }}">{{ \Illuminate\Support\Carbon::parse($pago->pago_fecha)->format('d/m/Y') }}@if ($nuevo) · nuevo @endif</span>
            @unless (\App\Services\Tramite\PagosDeEnsenanza::validado($pago))
                <x-tramite.badge tono="warning" icono="clock">Sin validar</x-tramite.badge>
            @endunless
            <span class="fw-semibold text-gray-900">{{ \App\Services\Tramite\Texto::soles($pago->pago_monto) }}</span></li>
    @endforeach
</ul>
