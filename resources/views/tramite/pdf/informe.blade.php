{{--
    Informe de Coordinación Académica para Dirección (App\Services\Tramite\Informes), con el formato del Informe
    Nº 657 que entregó Coordinación y el cierre de los informes para Dirección de la Escuela de Posgrado; los de
    Contabilidad usan informe-contable. Cabe en una hoja, como esos informes, aun con el director y el nombre del año
    cargados y nombres largos; con un texto más largo, el cierre y la firma pasan juntos a la segunda. Lo hace dompdf: CSS 2.1, tablas para
    alinear y Arial, que en el PDF sale como Helvetica (mide igual; Windows la muestra en Arial).
    Con $muestra (vista previa en el navegador) va dentro de una hoja y con la marca «Vista previa».
--}}
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Informe Nº {{ $informe->numero }}</title>
    <style>
        /* En una hoja, como los informes para Dirección de la Escuela: letra de 10 pt y poco margen arriba y abajo */
        @page {
            margin: 1.1cm 2.3cm 1.5cm;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            line-height: 1.2;
            color: #1e1e1e;
            margin: 0;
        }

        .muestra {
            background: #e9ebef;
            padding: 24px 12px;
        }

        .muestra .hoja {
            position: relative;
            max-width: 17cm;
            margin: 0 auto;
            padding: 1.6cm 2cm 1.4cm;
            background: #fff;
            box-shadow: 0 2px 12px rgba(0, 0, 0, .12);
        }

        /* En la ventana de la vista previa (tramite-ventana.js), que ya pone el fondo y la sombra */
        .en-ventana {
            padding: 0;
            background: #fff;
        }

        .en-ventana .hoja {
            max-width: none;
            min-height: 27.1cm;
            padding: 1.1cm 2.3cm 1.5cm;
            box-shadow: none;
        }

        .marca {
            position: absolute;
            top: 40%;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 64pt;
            font-weight: bold;
            color: rgba(40, 49, 132, .07);
            transform: rotate(-30deg);
            pointer-events: none;
        }

        .encabezado {
            width: 100%;
            border-collapse: collapse;
        }

        .encabezado td {
            vertical-align: middle;
        }

        .institucion {
            text-align: center;
            font-weight: bold;
            font-size: 11.5pt;
            line-height: 1.3;
        }

        .anio {
            margin-top: 5pt;
            text-align: center;
            font-style: italic;
            font-size: 9pt;
        }

        .titulo {
            margin-top: 9pt;
            text-align: center;
            font-size: 12pt;
            font-weight: bold;
            text-decoration: underline;
        }

        .datos {
            margin-top: 8pt;
            border-collapse: collapse;
            width: 100%;
        }

        .datos td {
            vertical-align: top;
            padding: 1pt 0;
        }

        .datos .clave {
            width: 2.3cm;
            font-weight: bold;
        }

        .datos .dos-puntos {
            width: 0.5cm;
        }

        .regla {
            margin: 6pt 0 2pt;
            border-top: 1.5px solid #1e1e1e;
        }

        h4 {
            margin: 7pt 0 2pt;
            font-size: 10pt;
        }

        p {
            margin: 0 0 4pt;
            text-align: justify;
        }

        .cierre {
            margin-top: 6pt;
        }

        .final {
            page-break-inside: avoid;
        }

        .firma {
            margin: 0.1cm auto 0;
            width: 8cm;
            text-align: center;
            font-size: 9.5pt;
            line-height: 1.2;
        }

        .firma-imagen {
            height: 1.6cm;
        }

        .firma-imagen img {
            max-height: 1.6cm;
            max-width: 6cm;
        }

        .firma-caja {
            height: 1.6cm;
            line-height: 1.6cm;
            color: #9a9a9a;
            font-size: 8pt;
        }

        .firma-linea {
            border-top: 1px solid #1e1e1e;
            padding-top: 3pt;
            font-weight: bold;
        }

        .iniciales {
            margin-top: 0.2cm;
            font-size: 7.5pt;
            line-height: 1.3;
        }

        .pie {
            position: fixed;
            bottom: -1.05cm;
            left: 0;
            right: 0;
            padding-top: 4pt;
            border-top: 1px solid #d0d0d0;
            text-align: center;
            font-size: 7.5pt;
            color: #6b6b6b;
        }

        .muestra .pie {
            position: static;
            margin-top: 0.8cm;
        }
    </style>
</head>

<body @if ($muestra) class="muestra" @endif>
    <div class="hoja">
        @if ($muestra)
            <div class="marca" aria-hidden="true">VISTA PREVIA</div>
        @else
            <div class="pie">
                Informe Nº {{ $informe->numero }} · Expediente {{ $expediente->codigo }} ·
                Escuela de Posgrado de la Universidad Nacional de Ucayali
            </div>
        @endif

        <table class="encabezado">
            <tr>
                <td style="width: 2cm;">
                    <img src="{{ public_path('assets_pdf/escudo-peru.png') }}" style="height: 1.5cm;" alt="Escudo del Perú">
                </td>
                <td class="institucion">UNIVERSIDAD NACIONAL DE UCAYALI<br>ESCUELA DE POSGRADO</td>
                <td style="width: 2cm; text-align: right;">
                    <img src="{{ public_path('assets_pdf/unu.png') }}" style="height: 1.5cm;" alt="Universidad Nacional de Ucayali">
                </td>
            </tr>
        </table>

        @if ($nombreDelAnio)
            <div class="anio">“{{ $nombreDelAnio }}”</div>
        @endif

        <div class="titulo">INFORME Nº {{ $informe->numero }}</div>

        <table class="datos">
            <tr>
                <td class="clave">PARA</td>
                <td class="dos-puntos">:</td>
                <td>{!! nl2br(e($informe->para)) !!}</td>
            </tr>
            <tr>
                <td class="clave">DE</td>
                <td class="dos-puntos">:</td>
                <td>{{ $de }}</td>
            </tr>
            <tr>
                <td class="clave">ASUNTO</td>
                <td class="dos-puntos">:</td>
                <td><strong>{{ $informe->asunto }}</strong></td>
            </tr>
            @if ($informe->referencia)
                <tr>
                    <td class="clave">REF.</td>
                    <td class="dos-puntos">:</td>
                    <td>{{ $informe->referencia }}</td>
                </tr>
            @endif
            <tr>
                <td class="clave">FECHA</td>
                <td class="dos-puntos">:</td>
                <td>{{ $fecha }}</td>
            </tr>
        </table>
        <div class="regla"></div>

        @foreach ($secciones as $titulo => $parrafos)
            <h4>{{ $titulo }}</h4>
            @foreach ($parrafos as $parrafo)
                <p>{{ $parrafo }}</p>
            @endforeach
        @endforeach

        <div class="final">
        <p class="cierre">{{ \App\Services\Tramite\Informes::CIERRE }}</p>
        <p>Atentamente,</p>

        <div class="firma">
            @if ($firma)
                <div class="firma-imagen"><img src="{{ $firma }}" alt="Firma"></div>
            @else
                <div class="firma-caja">Firma y sello</div>
            @endif
            <div class="firma-linea">{{ $informe->firmante_nombre }}</div>
            @if ($informe->firmante_documento)
                <div>DNI {{ $informe->firmante_documento }}</div>
            @endif
            <div>{{ $informe->firmante_cargo }}</div>
        </div>

        <div class="iniciales">{{ $iniciales }}<br>C.c.: Archivo</div>
        </div>

        @if ($muestra)
            <div class="pie">Informe Nº {{ $informe->numero }} · Expediente {{ $expediente->codigo }} · Escuela de Posgrado de la Universidad Nacional de Ucayali</div>
        @endif
    </div>
</body>

</html>
