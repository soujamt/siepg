{{-- Paso 1 de la solicitud: cuál necesita y, debajo de la elegida, qué le van a pedir. Usa $tipos, $tipo, $pagos y $enEspera. --}}
@php
    use App\Services\Tramite\PagosDeEnsenanza;
    use App\Services\Tramite\Texto;
@endphp
<h2 class="fs-1 fw-bold text-gray-900 mb-2" id="paso-titulo">¿Qué constancia necesitas?</h2>
<p class="fs-5 text-muted mb-8">{{ $tipos->count() === 1 ? 'Por ahora puedes pedir esta en línea. Debajo te decimos qué vas a necesitar.' : ($tipo ? 'Elige una. Debajo te decimos qué vas a necesitar.' : 'Elige una y te decimos qué vas a necesitar.') }}</p>
<div class="row g-5" role="group" aria-label="Constancias">
    @foreach ($tipos as $opcion)
        <div class="col-md-6" wire:key="tipo-{{ $opcion->getKey() }}">
            <button type="button" class="tramite-opcion" aria-pressed="{{ $opcion->is($tipo) ? 'true' : 'false' }}" wire:click="elegirTipo({{ $opcion->getKey() }})">
                <span class="marca" aria-hidden="true"><x-tramite.icon name="check" /></span>
                <span class="nombre">{{ $opcion->nombre }}</span>
                <span class="detalle">{{ $opcion->descripcion }}</span>
                <span class="precio">{{ Texto::soles($opcion->costo) }}</span>
            </button>
        </div>
    @endforeach
</div>
@if ($tipo)
    <div class="tramite-recuadro suave mt-8" wire:key="necesita-{{ $tipo->getKey() }}">
        <h3 class="fs-5 fw-bold text-gray-900 mb-4">Lo que necesitas para la {{ mb_strtolower($tipo->nombre) }}</h3>
        <ul class="tramite-lista">
            <li><x-tramite.icon name="credit-card" /><span>Un pago de <b>{{ Texto::soles($tipo->costo) }}</b> por «{{ $tipo->nombreDelConcepto() }}», validado por Contabilidad.
                @if ($pagos->isNotEmpty())
                    <x-tramite.badge tono="success" icono="check" class="ms-1">Tienes {{ $pagos->count() }} disponible{{ $pagos->count() > 1 ? 's' : '' }}</x-tramite.badge>
                @else
                    <x-tramite.badge tono="warning" icono="clock" class="ms-1">{{ ! $enEspera ? 'Aún no tienes uno' : (PagosDeEnsenanza::validado($enEspera) ? 'El tuyo ya no alcanza' : 'El tuyo está por validar') }}</x-tramite.badge>
                @endif</span></li>
            @foreach ($tipo->requisitos as $requisito)
                <li><x-tramite.icon name="file-type-pdf" /><span>Tu <b>{{ Texto::minuscula($requisito->nombre) }}</b> en PDF. {{ $requisito->descripcion }}</span></li>
            @endforeach
        </ul>
    </div>
@endif
