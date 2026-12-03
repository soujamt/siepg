@extends('tramite.correos.layout')

@section('resumen', "Tu expediente {$expediente->codigo} fue anulado.")

@section('contenido')
    <p style="margin: 0 0 16px;">
        Tu expediente <strong>{{ $expediente->codigo }}</strong> ({{ $tipo }}) fue anulado por el siguiente motivo:
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr>
            <td style="background-color: #F9F9F9; border-left: 4px solid #99A1B7; border-radius: 8px; padding: 16px; color: #252F4A;">
                {{ $motivo }}
            </td>
        </tr>
    </table>

    <p style="margin: 16px 0 0;">
        Tu pago quedó libre: puedes usarlo para una nueva solicitud.
        Si tienes dudas, comunícate con Secretaría Académica de la Escuela de Posgrado.
    </p>
@endsection

@section('boton', 'Ir a la plataforma')
