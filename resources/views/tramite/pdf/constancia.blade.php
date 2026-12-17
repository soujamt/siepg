{{--
    Constancia para imprimir y llevar a firma del director (App\Services\Tramite\ConstanciaPdf). Es el formato de la
    constancia de no adeudo que entregó la EPG, el mismo para las cuatro: solo cambia el título y el párrafo
    ($parrafo, armado con PlantillaConstancia a partir del texto del tipo).
    Lo hace dompdf: CSS 2.1 y tablas para alinear. Todo en Arial, que en el PDF sale como Helvetica: la fuente
    estándar del PDF, que mide igual (Windows la muestra en Arial).
    Con $muestra (vista previa del editor de tipos) la hoja lleva la marca MUESTRA y el recuadro de la firma.
--}}
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }} N° {{ $numero }}</title>
    <style>
        @page {
            margin: 1.4cm 2.2cm 3.3cm;
        }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 12pt;
            line-height: 1.5;
            color: #111111;
        }

        .encabezado {
            width: 100%;
            border-collapse: collapse;
        }

        .encabezado td {
            vertical-align: middle;
            text-align: center;
        }

        .universidad {
            font-size: 14.5pt;
            font-weight: bold;
            white-space: nowrap;
            color: #1F5FBF;
        }

        .escuela {
            margin-top: 2pt;
            font-size: 16pt;
            font-style: italic;
            font-weight: bold;
            color: #1F2F5F;
        }

        .titulo {
            margin: 1.5cm 0 1.1cm;
            text-align: center;
            font-size: 25pt;
            font-weight: bold;
            line-height: 1.15;
            color: #1F5FBF;
        }

        .suscribe {
            margin: 0;
            font-weight: bold;
            text-align: justify;
        }

        .hace-constar {
            margin: 0.6cm 0 0;
            font-weight: bold;
        }

        .texto {
            margin: 0.45cm 0 0;
            text-align: justify;
            text-indent: 1.3cm;
            line-height: 1.85;
        }

        .subrayado {
            text-decoration: underline;
        }

        /* Un dato que falta en SIEPG: se nota antes de imprimir */
        .falta {
            font-weight: bold;
            color: #B42318;
        }

        .lugar {
            margin: 0.8cm 0 0;
            text-align: right;
        }

        .firma {
            width: 8.5cm;
            margin: 3cm auto 0;
            text-align: center;
            font-size: 11pt;
            line-height: 1.4;
        }

        .firma-linea {
            padding-top: 3pt;
            border-top: 1px solid #111111;
            font-weight: bold;
        }

        .codigo {
            position: fixed;
            bottom: -1.1cm;
            left: 0;
            font-size: 10pt;
            font-weight: bold;
            color: #333333;
        }

        .pie {
            position: fixed;
            bottom: -2.7cm;
            left: -2.2cm;
            right: -2.2cm;
            padding: 8pt 2.2cm 16pt;
            border-top: 4pt solid #1F5FBF;
            background-color: #EAF1FB;
            text-align: center;
            font-size: 8.5pt;
            color: #1F2F5F;
        }

        /* Vista previa en el navegador (editor de tipos): la hoja A4 de 794 × 1123 px, sin los márgenes de @page */
        .muestra {
            position: relative;
            width: 794px;
            height: 1123px;
            padding: 1.4cm 2.2cm 0;
            box-sizing: border-box;
            overflow: hidden;
        }

        .muestra .codigo {
            bottom: 2.2cm;
            left: 2.2cm;
        }

        .muestra .pie {
            bottom: 0;
            left: 0;
            right: 0;
        }

        .muestra .firma {
            margin-top: 0.9cm;
        }

        .firma-caja {
            height: 1.6cm;
            margin-bottom: 0.25cm;
            border: 1px dashed #9AA3B5;
            border-radius: 6px;
            line-height: 1.6cm;
            font-size: 9pt;
            color: #5B6478;
        }

        .marca {
            position: fixed;
            top: 42%;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 110pt;
            font-weight: bold;
            letter-spacing: 6pt;
            color: rgba(196, 21, 63, 0.07);
            transform: rotate(-35deg);
        }
    </style>
</head>

<body @if ($muestra) class="muestra" @endif>
    @if ($muestra)
        <div class="marca">MUESTRA</div>
    @endif

    <div class="codigo">{{ $numero }}</div>
    <div class="pie">Carretera Federico Basadre Km. 6.00 · Pucallpa · www.unu.edu.pe/posgrado</div>

    <table class="encabezado">
        <tr>
            <td style="width: 2.6cm;">
                <img src="{{ public_path('assets_pdf/unu.png') }}" style="height: 2.4cm;" alt="Universidad Nacional de Ucayali">
            </td>
            <td>
                <div class="universidad">UNIVERSIDAD NACIONAL DE UCAYALI</div>
                <div class="escuela">Escuela de Posgrado</div>
            </td>
            <td style="width: 2.6cm;">
                <img src="{{ public_path('assets_pdf/posgrado.png') }}" style="height: 2.4cm;" alt="Escuela de Posgrado">
            </td>
        </tr>
    </table>

    <div class="titulo">{{ $titulo }}</div>

    <p class="suscribe">EL QUE SUSCRIBE, DIRECTOR DE LA ESCUELA DE POSGRADO DE LA UNIVERSIDAD NACIONAL DE UCAYALI.</p>

    <p class="hace-constar">HACE CONSTAR QUE:</p>

    <p class="texto">{!! $parrafo !!}</p>

    <p class="texto">Se expide la presente constancia a solicitud {{ $interesado }} para los fines que estime conveniente.</p>

    <p class="lugar">{{ $fecha }}</p>

    <div class="firma">
        @if ($muestra)
            <div class="firma-caja">Firma y sello del director</div>
        @endif
        <div class="firma-linea">{{ $director['nombre'] ?? ' ' }}</div>
        <div>{{ $director['cargo'] }}</div>
    </div>
</body>

</html>
