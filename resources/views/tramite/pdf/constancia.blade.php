{{--
    Constancia para imprimir y llevar a firma del director (App\Services\Tramite\ConstanciaPdf). Formato provisional.
    Lo hace dompdf: CSS 2.1, tablas para alinear y fuentes del PDF (Helvetica).
    El texto propio de cada tipo está en tramite/pdf/textos/{código del tipo}.blade.php.
--}}
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }} N° {{ $constancia->numero }}</title>
    <style>
        @page {
            margin: 1.8cm 2.5cm 2.4cm;
        }

        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 12pt;
            line-height: 1.5;
            color: #1e1e1e;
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
        }

        .universidad {
            font-size: 15pt;
        }

        .escuela {
            font-size: 16pt;
            margin-top: 2pt;
        }

        .titulo {
            margin-top: 1.3cm;
            text-align: center;
            font-size: 21pt;
            font-weight: bold;
            color: #283184;
        }

        .numero {
            margin-top: 2pt;
            text-align: center;
            font-weight: bold;
        }

        .suscribe {
            margin-top: 1cm;
            text-align: center;
            font-weight: bold;
        }

        .parrafo {
            margin: 0.7cm 0 0;
            text-align: justify;
        }

        .fecha {
            margin-top: 0.9cm;
            text-align: right;
        }

        .firma {
            margin: 2.8cm auto 0;
            width: 8cm;
            padding-top: 4pt;
            border-top: 1px solid #1e1e1e;
            text-align: center;
            font-size: 11pt;
            font-weight: bold;
        }

        .pie {
            position: fixed;
            bottom: -1.5cm;
            left: 0;
            right: 0;
            padding-top: 4pt;
            border-top: 1px solid #d0d0d0;
            text-align: center;
            font-size: 8pt;
            color: #6b6b6b;
        }
    </style>
</head>

<body>
    <div class="pie">
        Constancia N° {{ $constancia->numero }} · Expediente {{ $expediente->codigo }} ·
        Escuela de Posgrado de la Universidad Nacional de Ucayali
    </div>

    <table class="encabezado">
        <tr>
            <td style="width: 2.4cm;">
                <img src="{{ public_path('assets_pdf/unu.png') }}" style="height: 2.5cm;" alt="Universidad Nacional de Ucayali">
            </td>
            <td class="institucion">
                <div class="universidad">UNIVERSIDAD NACIONAL DE UCAYALI</div>
                <div class="escuela">Escuela de Posgrado</div>
            </td>
            <td style="width: 2.4cm; text-align: right;">
                <img src="{{ public_path('assets_pdf/posgrado.png') }}" style="height: 2.5cm;" alt="Escuela de Posgrado">
            </td>
        </tr>
    </table>

    <div class="titulo">{{ $titulo }}</div>
    <div class="numero">N° {{ $constancia->numero }}</div>

    <div class="suscribe">
        EL QUE SUSCRIBE, DIRECTOR DE LA ESCUELA DE POSGRADO<br>
        DE LA UNIVERSIDAD NACIONAL DE UCAYALI,<br>
        <br>
        HACE CONSTAR QUE:
    </div>

    <p class="parrafo">@include($texto)</p>

    <p class="parrafo">
        Se expide la presente constancia a solicitud {{ $interesado }} para los fines que estime conveniente.
    </p>

    <div class="fecha">{{ $fecha }}</div>

    <div class="firma">Director de la Escuela de Posgrado</div>
</body>

</html>
