{{--
    Lo que se pidió y con qué pago. Al personal, además, quién es y cómo contactarlo.
    Uso: <x-tramite.expediente.datos :expediente="$expediente" />  ·  estudiante: solo lo de su solicitud
--}}
@props(['expediente', 'estudiante' => false])
@php
    $persona = $expediente->persona;
    $pago = $expediente->pago;
    $libre = $expediente->estado === \App\Enums\Tramite\EstadoExpediente::Anulado;
@endphp
<x-tramite.tarjeta :titulo="$estudiante ? 'Lo que pediste' : 'Datos de la solicitud'" {{ $attributes }}>
    <table class="table table-row-dashed fs-6 gy-3 mb-0 tramite-datos">
        <tbody>
            @unless ($estudiante)
                <tr><th scope="row">Estudiante</th><td class="cifra"><span class="text-nowrap">{{ \App\Services\Tramite\Identidad::de($persona) }}</span> · {{ $expediente->nombrePrograma() }}</td></tr>
                <tr><th scope="row">Contacto</th><td class="cifra">{{ $persona->correo ?: 'Sin correo' }} · <span class="text-nowrap">{{ $persona->celular ?: 'sin celular' }}</span></td></tr>
            @endunless
            @if (! $estudiante || filled($expediente->finalidad))
                <tr><th scope="row">Para el trámite de</th><td class="cifra">{{ $expediente->finalidad ?: 'No lo indicó' }}</td></tr>
            @endif
            @if ($expediente->comentario)
                <tr><th scope="row">Comentario</th><td class="cifra">{{ $expediente->comentario }}</td></tr>
            @endif
            <tr><th scope="row">Pago</th><td class="cifra">S/&nbsp;{{ number_format((float) $pago->pago_monto, 2) }} · Operación {{ $pago->pago_operacion }} ·
                <x-tramite.fecha :de="\Illuminate\Support\Carbon::parse($pago->pago_fecha)" :hora="false" />&nbsp;
                @if ($libre)
                    <x-tramite.badge icono="lock-open">{{ $expediente->seCerroSuCuenta() ? 'Sin usar' : 'Quedó libre' }}</x-tramite.badge>
                @else
                    <x-tramite.badge tono="success" icono="circle-check">Validado</x-tramite.badge>
                @endif
            </td></tr>
            <tr><th scope="row">{{ $estudiante ? 'Pedida' : 'Registrada' }}</th><td class="cifra"><x-tramite.fecha :de="$expediente->created_at" /></td></tr>
        </tbody>
    </table>
</x-tramite.tarjeta>
