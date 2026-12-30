{{--
    Paso 2 de la solicitud, sin un pago que sirva: primero hay que pagar. Si ya registró uno que todavía no puede usar ($enEspera), se le
    dice por qué y no se le pide pagar otra vez. Usa $tipo y $enEspera.
--}}
@php
    use App\Services\Tramite\Contacto;
    use App\Services\Tramite\PagosDeEnsenanza;
    use App\Services\Tramite\Texto;
    use Illuminate\Support\Carbon;

    $corto = $enEspera && PagosDeEnsenanza::validado($enEspera);
@endphp
<h2 class="fs-1 fw-bold text-gray-900 mb-2" id="paso-titulo">{{ ! $enEspera ? 'Primero, tu pago' : ($corto ? 'Tu pago ya no alcanza' : 'Falta que Contabilidad valide tu pago') }}</h2>
@if ($corto)
    <p class="fs-5 text-muted mb-7">Pagaste {{ Texto::soles($enEspera->pago_monto) }} el {{ Carbon::parse($enEspera->pago_fecha)->format('d/m/Y') }}, y ahora la {{ mb_strtolower($tipo->nombre) }} cuesta {{ Texto::soles($tipo->costo) }}. Escribe a
        <a href="mailto:{{ Contacto::CONTABILIDAD }}" class="fw-semibold">{{ Contacto::CONTABILIDAD }}</a> y pregunta cómo completar la diferencia.</p>
@elseif ($enEspera)
    <p class="fs-5 text-muted mb-7">Registraste uno de {{ Texto::soles($enEspera->pago_monto) }}, operación {{ $enEspera->pago_operacion }}, pagado el {{ Carbon::parse($enEspera->pago_fecha)->format('d/m/Y') }}. Cuando lo valide, vuelve aquí para continuar: no tienes que pagar otra vez.</p>
@else
    <p class="fs-5 text-muted mb-7">No tienes un pago de «{{ $tipo->nombreDelConcepto() }}» sin usar. Te falta esto:</p>
    <ol class="tramite-despues">
        <li><span>Paga <b>{{ Texto::soles($tipo->costo) }}</b> en el banco.</span></li>
        <li><span>Registra tu voucher en <b>Mis pagos</b>, con el concepto «{{ $tipo->nombreDelConcepto() }}».</span></li>
        <li><span>Cuando Contabilidad lo valide, vuelve aquí para continuar.</span></li>
    </ol>
@endif
<div class="mt-2 mb-9"><x-tramite.enlace :href="route('plataforma.pago')" icono="credit-card" color="primary">Ir a Mis pagos</x-tramite.enlace></div>
<div class="tramite-recuadro suave">
    <h3 class="fs-5 fw-bold text-gray-900 mb-4">Mientras tanto, prepara tus documentos en PDF</h3>
    <ul class="tramite-lista">
        @foreach ($tipo->requisitos as $requisito)
            <li><x-tramite.icon name="file-type-pdf" /><span>Tu <b>{{ Texto::minuscula($requisito->nombre) }}</b>. {{ $requisito->descripcion }}</span></li>
        @endforeach
    </ul>
</div>
