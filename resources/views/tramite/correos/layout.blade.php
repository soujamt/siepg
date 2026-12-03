{{--
    Plantilla de los correos del módulo de trámite. Usa tablas y estilos en línea porque los clientes
    de correo (Gmail, Outlook) ignoran casi todo el CSS. Colores de Metronic 8.3.3; la franja superior
    lleva el verde y el amarillo del escudo de Posgrado.

    Secciones: resumen (texto de vista previa en la bandeja), contenido, boton (texto del botón a $enlace).
    El título es el asunto del correo. Al enviar, el logo va incrustado ($message->embed);
    en la vista previa del navegador ($vistaPrevia) se usa su URL.
--}}
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $asunto }}</title>
</head>

<body style="margin: 0; padding: 0; background-color: #F1F4F8; font-family: Inter, Helvetica, Arial, sans-serif; color: #252F4A; -webkit-text-size-adjust: 100%;">
    <div style="display: none; max-height: 0; overflow: hidden; mso-hide: all;">@yield('resumen')</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #F1F4F8;">
        <tr>
            <td align="center" style="padding: 32px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                    style="max-width: 600px; background-color: #FFFFFF; border: 1px solid #E9EDF3; border-radius: 12px; overflow: hidden;">

                    {{-- Franja con los colores del escudo --}}
                    <tr>
                        <td style="padding: 0; font-size: 0; line-height: 0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td height="6" style="height: 6px; background-color: #1E8E3E; width: 70%;"></td>
                                    <td height="6" style="height: 6px; background-color: #F5C518; width: 30%;"></td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Encabezado: logo de Posgrado --}}
                    <tr>
                        <td style="padding: 28px 32px 20px; border-bottom: 1px solid #F1F1F4;">
                            @php($logo = public_path('assets-tramite/media/correo/logo-texto-pg.png'))
                            <img src="{{ $vistaPrevia ? asset('assets-tramite/media/correo/logo-texto-pg.png') : $message->embed($logo) }}"
                                alt="Escuela de Posgrado UNU" width="180" height="72" style="display: block; border: 0; height: 72px; width: 180px;">
                        </td>
                    </tr>

                    {{-- Contenido --}}
                    <tr>
                        <td style="padding: 32px; font-size: 15px; line-height: 24px;">
                            <h1 style="margin: 0 0 20px; font-size: 20px; line-height: 28px; font-weight: 700; color: #071437;">{{ $asunto }}</h1>

                            <p style="margin: 0 0 16px;">Hola {{ $nombre }}:</p>

                            @yield('contenido')

                            @hasSection('boton')
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top: 28px;">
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

                            <p style="margin: 28px 0 0; color: #4B5675;">
                                Atentamente,<br>
                                <strong style="color: #252F4A;">Secretaría Académica</strong><br>
                                Escuela de Posgrado – Universidad Nacional de Ucayali
                            </p>
                        </td>
                    </tr>

                    {{-- Pie --}}
                    <tr>
                        <td style="padding: 20px 32px; background-color: #F9FAFB; border-top: 1px solid #F1F1F4; font-size: 12px; line-height: 18px; color: #78829D;">
                            Este es un correo automático del trámite documentario: por favor, no lo respondas.
                            Para consultas, acércate a Secretaría Académica de la Escuela de Posgrado.<br>
                            <a href="https://www.unu.edu.pe/posgrado/index.php" target="_blank" style="color: #1B84FF; text-decoration: none;">www.unu.edu.pe/posgrado</a>
                        </td>
                    </tr>
                </table>

                <div style="max-width: 600px; padding: 16px 8px 0; font-size: 12px; line-height: 18px; color: #99A1B7; text-align: center;">
                    © {{ date('Y') }} Escuela de Posgrado · Universidad Nacional de Ucayali · Pucallpa, Perú
                </div>
            </td>
        </tr>
    </table>
</body>

</html>
