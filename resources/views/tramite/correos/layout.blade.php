{{--
    Plantilla de los correos del módulo. Va con tablas y estilos en línea, que es lo que entienden Gmail y Outlook; el <style> solo ajusta
    el celular. La letra Rubik no viaja en un correo: se ve si está instalada y, si no, la del sistema. Los grises pasan de 4,5:1.

    Recibe de App\Mail\Tramite\CorreoTramite: $asunto, $titulo, $nombre, $firma (la oficina que lo envía), $escribir (a dónde escribir si
    hay una duda) y $vistaPrevia. Secciones: resumen (lo que se lee en la bandeja junto al asunto) y contenido, con las piezas
    x-tramite.correo.*. Al enviar, el logo va incrustado; en la vista previa del navegador se usa su URL.
--}}
@php
    $logo = 'assets-tramite/media/correo/logo-texto-pg.png';
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $asunto }}</title>
    <style>
        @media (max-width: 480px) {
            .correo-fondo { padding: 16px 10px !important; }
            .correo-tarjeta { padding: 22px 20px !important; }
            .correo-pie { padding: 16px 20px 0 !important; }
            .correo-dato td { display: block !important; width: auto !important; }
            .correo-dato td:first-child { padding: 6px 0 0 !important; }
            .correo-dato td:last-child { padding: 0 0 6px !important; }
        }
    </style>
</head>

<body style="margin:0;padding:0;background-color:#F4F5F7;color-scheme:light;-webkit-text-size-adjust:100%;">
    <div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">@yield('resumen')</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F4F5F7;">
        <tr>
            <td class="correo-fondo" align="center" style="padding:32px 16px;font-family:Rubik,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#252F4A;">
                <!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;margin:0 auto;border-collapse:separate;text-align:left;">
                    <tr>
                        <td class="correo-tarjeta" style="background-color:#FFFFFF;border:1px solid #E6E9F0;border-radius:14px;padding:28px 32px 26px;">
                            <img src="{{ $vistaPrevia ? asset($logo) : $message->embed(public_path($logo)) }}" width="156" height="60"
                                alt="Escuela de Posgrado de la UNU" style="display:block;margin:0 0 24px;border:0;width:156px;height:60px;">
                            <h1 style="margin:0 0 18px;font-size:23px;line-height:1.3;font-weight:600;letter-spacing:-.01em;color:#071437;">{{ $titulo }}</h1>
                            <x-tramite.correo.parrafo :abajo="14">Hola, {{ $nombre }}:</x-tramite.correo.parrafo>
                            @yield('contenido')
                            <p style="margin:0;font-size:16px;line-height:1.5;color:#252F4A;"><b style="font-weight:600;color:#071437;">{{ $firma }}</b><br>Escuela de Posgrado de la UNU</p>
                        </td>
                    </tr>
                    <tr>
                        <td class="correo-pie" style="padding:20px 32px 0;font-size:14px;line-height:1.6;color:#5F6982;">
                            Este correo lo envía el sistema de trámites y nadie lee las respuestas. Si tienes una duda, escribe a <x-tramite.correo.enlace :correo="$escribir" />.<br>{{ \App\Services\Tramite\Contacto::DIRECCION }}
                        </td>
                    </tr>
                </table>
                <!--[if mso]></td></tr></table><![endif]-->
            </td>
        </tr>
    </table>
</body>

</html>
