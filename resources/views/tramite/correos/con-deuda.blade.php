@extends('tramite.correos.layout')

@section('resumen', "Contabilidad encontró un saldo pendiente de {$monto} en tu expediente {$expediente->codigo}.")

@section('contenido')
    <p style="margin: 0 0 16px;">
        Contabilidad revisó tus pagos para el expediente <strong>{{ $expediente->codigo }}</strong> ({{ $tipo }})
        y encontró un saldo pendiente de <strong>{{ $monto }}</strong>:
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr>
            <td style="background-color: #FFEEF3; border-left: 4px solid #F8285A; border-radius: 8px; padding: 16px; color: #252F4A;">
                {{ $detalle }}
            </td>
        </tr>
    </table>

    <p style="margin: 16px 0 0;">
        <strong>Qué hacer:</strong> paga el saldo y registra el pago en <strong>Mis pagos</strong> de la plataforma.
        Cuando Contabilidad lo valide, abre tu expediente y pulsa <strong>«Ya pagué: avisar a Contabilidad»</strong>
        para que vuelva a revisar tus pagos. Tu constancia sigue su trámite después.
    </p>
@endsection

@section('boton', 'Ir a la plataforma')
