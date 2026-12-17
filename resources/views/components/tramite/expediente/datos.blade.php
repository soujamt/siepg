{{-- Datos del estudiante y del pago, leídos de SIEPG. Uso: <x-tramite.expediente.datos :expediente="$expediente" /> --}}
@props(['expediente'])
@php
    $persona = $expediente->persona;
    $pago = $expediente->pago;
@endphp
<x-tramite.tarjeta titulo="Estudiante y pago" subtitulo="Datos de SIEPG" icono="user" tono="tono-azul">
    <dl class="tramite-datos">
        <dt>Nombre</dt>
        <dd>{{ \App\Services\Tramite\Texto::titulo($persona->nombre_completo) }}</dd>
        <dt>Documento</dt>
        <dd>{{ $persona->numero_documento }}</dd>
        <dt>Código</dt>
        <dd>{{ $expediente->admitido?->admitido_codigo ?? '—' }}</dd>
        <dt>Programa</dt>
        <dd>{{ $expediente->nombrePrograma() }}</dd>
        <dt>Correo</dt>
        <dd>{{ $persona->correo ?: '—' }}</dd>
        <dt>Celular</dt>
        <dd>{{ $persona->celular ?: '—' }}</dd>
        <dt>Pago</dt>
        <dd>
            Operación {{ $pago->pago_operacion }} · S/ {{ number_format((float) $pago->pago_monto, 2) }}
            <div class="text-muted fs-7 fw-semibold">
                {{ $pago->concepto_pago?->concepto_pago }} · {{ \Illuminate\Support\Carbon::parse($pago->pago_fecha)->format('d/m/Y') }} · validado por Contabilidad
            </div>
        </dd>
        @if ($expediente->finalidad)
            <dt>Para el trámite de</dt>
            <dd>{{ $expediente->finalidad }}</dd>
        @endif
        @if ($expediente->comentario)
            <dt>Comentario</dt>
            <dd>{{ $expediente->comentario }}</dd>
        @endif
    </dl>
</x-tramite.tarjeta>
