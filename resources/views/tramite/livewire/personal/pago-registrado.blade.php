{{--
    Un pago que registró en Mis pagos después de que se le informó la deuda. comoDocumento: con el voucher a la mano, al comprobar el
    aviso; si no, en una línea y con el enlace para validarlo en SIEPG, si quien mira puede entrar ahí. Usa $pago.
--}}
@php
    use App\Services\Tramite\PagosDeEnsenanza;
    use App\Services\Tramite\Texto;
    use Illuminate\Support\HtmlString;

    $validado = PagosDeEnsenanza::validado($pago);
    $insignia = Blade::render('<x-tramite.badge :tono="$tono" :icono="$icono">{{ $texto }}</x-tramite.badge>', $validado
        ? ['tono' => 'success', 'icono' => 'circle-check', 'texto' => 'Validado']
        : ['tono' => 'warning', 'icono' => 'clock', 'texto' => 'Sin validar']);
    $dia = \Illuminate\Support\Carbon::parse($pago->pago_fecha);
@endphp
@if ($comoDocumento)
    <x-tramite.documento :nombre="new HtmlString(e('Pago de ' . Texto::soles($pago->pago_monto)) . ' ' . $insignia)" icono="receipt" boton="Ver voucher"
        :href="$pago->pago_voucher_url ? asset($pago->pago_voucher_url) : null" wire:key="pago-nuevo-{{ $pago->id_pago }}">Operación {{ $pago->pago_operacion }} · <x-tramite.fecha :de="$dia" :hora="false" /></x-tramite.documento>
@else
    <dd class="cifra" wire:key="pago-nuevo-{{ $pago->id_pago }}">{{ Texto::soles($pago->pago_monto) }} {!! $insignia !!}
        <div class="tramite-aclara">Operación {{ $pago->pago_operacion }} · pagado el <x-tramite.fecha :de="$dia" :hora="false" />
            @if (! $validado && $puedeValidar)
                · <a href="{{ route('contable.pago') }}" class="tramite-enlace" target="_blank" rel="noopener">Validarlo en SIEPG</a>
            @endif</div></dd>
@endif
