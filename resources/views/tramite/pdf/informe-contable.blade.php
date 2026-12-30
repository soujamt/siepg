{{--
    Informe de Contabilidad (App\Services\Tramite\Informes), con el formato de los informes del Área contable
    (Nº 270 de no adeudo y Nº 239 de verificación de pagos), en Arial como todos los documentos del módulo:
    encabezado con el RUC, el nombre del año en mayúsculas y la firma con «ÁREA CONTABLE».
    Lo hace dompdf: CSS 2.1 y tablas para alinear. Con $muestra (vista previa en el navegador) va dentro de una hoja
    y con la marca «Vista previa».
    En el PDF, Arial sale como Helvetica, la fuente estándar del PDF que mide igual (Windows la muestra en Arial).
    Interlineado 1.4, más holgado que el sencillo del Word. Si no cabe en una hoja, la última sección pasa a la otra
    junto con el cierre y la firma. Lo que no debe partirse va en .junto (white-space: nowrap).
--}}
@php
    $conPunto = fn (string $texto) => rtrim($texto, " .") . '.';
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Informe Nº {{ $informe->numero }}</title>
    <style>
        @page {
            margin: 1.2cm 2.8cm 1cm;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11pt;
            line-height: 1.4;
            color: #000;
            margin: 0;
        }

        .muestra {
            background: #e9ebef;
            padding: 24px 12px;
        }

        .muestra .hoja {
            position: relative;
            max-width: 15.4cm;
            margin: 0 auto;
            padding: 1.2cm 2.2cm 1cm;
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
            min-height: 27.5cm;
            padding: 1.2cm 2.8cm 1cm;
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
            padding: 0;
        }

        .institucion {
            text-align: center;
            font-weight: bold;
            font-size: 12pt;
            line-height: 1.25;
        }

        .anio {
            margin-top: 6pt;
            text-align: center;
            font-weight: bold;
            font-size: 8pt;
        }

        .titulo {
            margin-top: 16pt;
            font-size: 11pt;
            font-weight: bold;
            text-decoration: underline;
        }

        .datos {
            margin-top: 12pt;
            border-collapse: collapse;
            width: 100%;
        }

        .datos td {
            vertical-align: top;
            padding: 0 0 3pt;
        }

        .datos .clave {
            width: 2.4cm;
        }

        .datos .dos-puntos {
            width: 0.6cm;
        }

        h4 {
            margin: 12pt 0 4pt;
            font-size: 11pt;
            font-weight: bold;
            page-break-after: avoid;
        }

        p {
            margin: 0 0 6pt;
            text-align: justify;
        }

        .cuadro {
            margin: 2pt 0 6pt 0.7cm;
            padding: 0;
        }

        .cuadro li {
            margin: 0 0 3pt;
        }

        .junto {
            white-space: nowrap;
        }

        .cierre {
            margin-top: 10pt;
        }

        .final {
            page-break-inside: avoid;
        }

        .firma {
            margin: 0 auto;
            width: 7cm;
            text-align: center;
            line-height: 1.25;
        }

        .firma-espacio {
            height: 1.8cm;
        }

        .firma-espacio img {
            max-height: 1.8cm;
            max-width: 6cm;
        }

        .firma-linea {
            border-top: 1px solid #000;
            padding-top: 3pt;
        }

        .iniciales {
            margin-top: 0.4cm;
            font-size: 8pt;
            font-style: italic;
            line-height: 1.25;
        }
    </style>
</head>

<body @if ($muestra) class="muestra" @endif>
    <div class="hoja">
        @if ($muestra)
            <div class="marca" aria-hidden="true">VISTA PREVIA</div>
        @endif

        <table class="encabezado">
            <tr>
                <td style="width: 2.2cm;">
                    <img src="{{ public_path('assets_pdf/escudo-peru.png') }}" style="height: 1.9cm;" alt="Escudo del Perú">
                </td>
                <td class="institucion">UNIVERSIDAD NACIONAL DE UCAYALI<br>RUC 20154598244<br>ESCUELA DE POSGRADO</td>
                <td style="width: 2.2cm; text-align: right;">
                    <img src="{{ public_path('assets_pdf/unu.png') }}" style="height: 1.9cm;" alt="Universidad Nacional de Ucayali">
                </td>
            </tr>
        </table>

        @if ($nombreDelAnio)
            <div class="anio">“{{ mb_strtoupper($nombreDelAnio) }}”</div>
        @endif

        <div class="titulo">INFORME Nº {{ $informe->numero }}</div>

        <table class="datos">
            <tr>
                <td class="clave">PARA</td>
                <td class="dos-puntos">:</td>
                <td>
                    @if ($para['nombre'])
                        <strong>{{ $para['nombre'] }}</strong><br>
                    @endif
                    {!! nl2br(e($para['cargo'])) !!}
                </td>
            </tr>
            <tr>
                <td class="clave">DE</td>
                <td class="dos-puntos">:</td>
                <td><strong>{{ $de['nombre'] }}</strong><br>{{ $de['cargo'] }}</td>
            </tr>
            <tr>
                <td class="clave">ASUNTO</td>
                <td class="dos-puntos">:</td>
                <td><strong>{{ $informe->asunto }}</strong></td>
            </tr>
            <tr>
                <td class="clave">FECHA</td>
                <td class="dos-puntos">:</td>
                <td>{{ $fecha }}</td>
            </tr>
        </table>

        @foreach ($secciones as $titulo => $parrafos)
            @if ($loop->last)
                {{-- La última sección va con el cierre y la firma: si no caben, pasan juntas a la otra hoja --}}
                <div class="final">
            @endif
            <h4>{{ $titulo }}</h4>
            @foreach ($parrafos as $parrafo)
                <p>{!! $parrafo !!}</p>
            @endforeach
            @if ($titulo === 'II. ANÁLISIS' && $cuadro)
                <ul class="cuadro">
                    @foreach ($cuadro as $fila)
                        <li>
                            <strong>{{ $fila['ciclo'] }}:</strong>
                            @if ($fila['detalle'] !== '')
                                {{ $conPunto($fila['detalle']) }}
                            @endif
                            @if ($fila['saldo'] > 0)
                                {{ $fila['detalle'] !== '' ? 'Saldo pendiente:' : 'saldo pendiente de' }}
                                <strong class="junto">S/ {{ number_format($fila['saldo'], 2) }}</strong>.
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        @endforeach

            <p class="cierre">{{ \App\Services\Tramite\Informes::CIERRE }}</p>
            <p>Atentamente,</p>

            <div class="firma">
                <div class="firma-espacio">
                    @if ($firma)
                        <img src="{{ $firma }}" alt="Firma">
                    @endif
                </div>
                <div class="firma-linea">{{ $firmante }}</div>
                <div>ÁREA CONTABLE</div>
            </div>

            <div class="iniciales">{{ $iniciales }}<br>C.c.<br>Archivo</div>
        </div>
    </div>
</body>

</html>
