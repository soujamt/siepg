{{--
    Plantilla de los correos del módulo de trámite. Usa tablas y estilos en línea porque los clientes
    de correo (Gmail, Outlook) ignoran casi todo el CSS. Colores de Metronic 8.3.3.

    Secciones: resumen (texto de vista previa en la bandeja), contenido, boton (texto del botón a $enlace).
    Al enviar, el logo va incrustado en el correo ($message->embed); en la vista previa ($vistaPrevia) se usa su URL.
--}}
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>{{ $asunto }}</title>
</head>

<body style="margin: 0; padding: 0; background-color: #F5F8FA; font-family: Inter, Helvetica, Arial, sans-serif; color: #252F4A;">
    <div style="display: none; max-height: 0; overflow: hidden;">@yield('resumen')</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #F5F8FA;">
        <tr>
            <td align="center" style="padding: 32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 560px;">
                    <tr>
                        <td align="center" style="padding-bottom: 24px;">
                            @php($logo = public_path('assets-tramite/media/correo/logo-pg.png'))
                            <img src="{{ $vistaPrevia ? asset('assets-tramite/media/correo/logo-pg.png') : $message->embed($logo) }}"
                                alt="Escuela de Posgrado UNU" width="47" height="56" style="display: block; border: 0;">
                            <div style="margin-top: 10px; font-size: 14px; font-weight: 600; color: #4B5675;">
                                Escuela de Posgrado · UNU
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color: #FFFFFF; border: 1px solid #F1F1F4; border-radius: 12px; padding: 32px; font-size: 15px; line-height: 24px;">
                            <p style="margin: 0 0 16px;">Hola {{ $nombre }}:</p>

                            @yield('contenido')

                            @hasSection('boton')
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top: 24px;">
                                    <tr>
                                        <td style="background-color: #1B84FF; border-radius: 8px;">
                                            <a href="{{ $enlace }}" target="_blank"
                                                style="display: inline-block; padding: 12px 24px; font-size: 15px; font-weight: 600; color: #FFFFFF; text-decoration: none;">
                                                @yield('boton')
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            <p style="margin: 24px 0 0;">Atentamente,<br>Escuela de Posgrado</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 24px 8px 0; font-size: 12px; line-height: 18px; color: #99A1B7; text-align: center;">
                            Este es un correo automático del trámite documentario de la Escuela de Posgrado.
                            Por favor, no respondas a este mensaje.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
