{{-- Contabilidad encontró un saldo: de qué ciclos, el total y qué hacer. Usa $saldo (App\Services\Tramite\Saldo). --}}
@extends('tramite.correos.layout')
@php
    use App\Services\Tramite\Contacto;
    use App\Services\Tramite\Texto;
    use Illuminate\Support\HtmlString;

    $celda = 'padding:6px 0;font-size:16px;color:#252F4A;';
    $total = 'padding:' . ($saldo->ciclos ? '10px 0 0;border-top:1px solid #F2C9D2' : '0') . ';font-size:16px;font-weight:600;color:#071437;';
    $pasos = [
        'Paga el saldo en el banco.',
        new HtmlString('Registra el pago en <b style="font-weight:600;">Mis pagos</b> y espera a que lo validemos.'),
        new HtmlString('Entra a tu trámite y pulsa <b style="font-weight:600;">Ya pagué: avisar a Contabilidad</b>.'),
    ];
@endphp

@section('resumen', 'Te falta pagar ' . $saldo->monto('tu saldo pendiente') . '. Cuando te pongas al día, tu trámite sigue donde se quedó.')

@section('contenido')
    <x-tramite.correo.parrafo>
        Para tu expediente <span style="white-space:nowrap;">{{ $expediente->codigo }}</span> revisamos tus pagos de enseñanza y encontramos {{ $saldo->ciclos ? (count($saldo->ciclos) === 1 ? 'un ciclo con saldo' : 'ciclos con saldo') : 'un saldo pendiente' }}. Tu constancia sigue cuando te pongas al día.
    </x-tramite.correo.parrafo>

    <x-tramite.correo.recuadro tono="peligro" titulo="Lo que falta pagar">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
            @foreach ($saldo->ciclos as $fila)
                <tr>
                    <td style="{{ $celda }}">{{ $fila['ciclo'] }}</td>
                    <td align="right" style="{{ $celda }}white-space:nowrap;">{{ Texto::soles($fila['saldo']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td style="{{ $total }}">Total</td>
                <td align="right" style="{{ $total }}white-space:nowrap;">{{ $saldo->monto('Pregúntalo a Contabilidad') }}</td>
            </tr>
        </table>
    </x-tramite.correo.recuadro>

    <x-tramite.correo.pasos :pasos="$pasos" />

    <x-tramite.correo.boton :href="$enlace">Ver mi saldo</x-tramite.correo.boton>

    <x-tramite.correo.parrafo>¿Ya pagaste y no figura? Envía tu comprobante a <x-tramite.correo.enlace :correo="Contacto::CONTABILIDAD" />.</x-tramite.correo.parrafo>
@endsection
