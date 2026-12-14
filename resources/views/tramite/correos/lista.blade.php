@extends('tramite.correos.layout')

@section('resumen', 'Tu '.mb_strtolower($tipo).' ya está firmada. Puedes recogerla en Secretaría Académica.')

@section('contenido')
    <p style="margin: 0 0 16px;">
        Tu {{ mb_strtolower($tipo) }} ya está firmada por el director y <strong>lista para recoger</strong>.
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
        style="background-color: #DFFFEA; border-radius: 8px;">
        @if ($numero)
            <tr>
                <td style="padding: 16px 16px 4px; color: #4B5675; width: 40%;">Constancia</td>
                <td style="padding: 16px 16px 4px; font-weight: 600;">N° {{ $numero }}</td>
            </tr>
        @endif
        <tr>
            <td style="padding: {{ $numero ? '4px' : '16px' }} 16px 16px; color: #4B5675; width: 40%;">Expediente</td>
            <td style="padding: {{ $numero ? '4px' : '16px' }} 16px 16px; font-weight: 600;">{{ $expediente->codigo }}</td>
        </tr>
    </table>

    <p style="margin: 16px 0 0;">
        Puedes recogerla en Secretaría Académica de la Escuela de Posgrado. Lleva tu documento de identidad;
        si va otra persona, Secretaría anotará su nombre y documento.
    </p>
@endsection

@section('boton', 'Ver mi expediente')
