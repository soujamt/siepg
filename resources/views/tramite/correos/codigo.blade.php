{{-- El código para confirmar su correo. Se copia o se escribe: por eso va grande, partido en dos y solo en su recuadro. --}}
@extends('tramite.correos.layout')

@section('resumen', 'Escríbelo en la página donde creaste tu cuenta. Sirve durante ' . \App\Services\Tramite\RegistroDeCuenta::MINUTOS . ' minutos.')

@section('contenido')
    <x-tramite.correo.parrafo>Escribe este código en la página donde creaste tu cuenta.</x-tramite.correo.parrafo>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;border-collapse:separate;">
        <tr>
            <td align="center" style="padding:22px 20px 20px;border:1px solid #F9D98B;border-radius:10px;background-color:#FEFAF0;">
                <p style="margin:0;font-size:34px;line-height:1.2;font-weight:600;letter-spacing:.16em;color:#071437;">{{ $codigo }}</p>
                <p style="margin:8px 0 0;font-size:15px;line-height:1.5;color:#252F4A;">Sirve durante {{ \App\Services\Tramite\RegistroDeCuenta::MINUTOS }} minutos.</p>
            </td>
        </tr>
    </table>

    <x-tramite.correo.parrafo>¿No fuiste tú? No hagas nada: sin el código, nadie puede crear una cuenta con tu correo.</x-tramite.correo.parrafo>
@endsection
