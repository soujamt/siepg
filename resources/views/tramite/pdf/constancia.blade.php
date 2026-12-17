{{--
    Constancia para imprimir y llevar a firma del director (App\Services\Tramite\ConstanciaPdf), igual al Word de la
    Oficina de Posgrado: medidas, fuentes e imágenes salen del PDF que exporta Word de sus constancias.
    - El fondo (la franja, los logos, «UNIVERSIDAD NACIONAL DE UCAYALI», «Escuela de Posgrado» y los círculos de
      las esquinas) es la hoja del Word sin texto, a 300 ppp: fondo.png.
    - El título es el WordArt en Impact, estirado y con borde y sombra: una imagen de TituloConstancia.
    - El texto va en Carlito, libre y con las medidas de la Calibri Light del Word: 14 pt «EL QUE SUSCRIBE», 13 pt
      «HACE CONSTAR QUE:» y la fecha, 12 pt el párrafo; lo resaltado va engrosado como lo hace Word
      (LienzoConstancia). El pie, en Carlito negrita cursiva de 8 pt bajo una línea de 0,75 pt. En el PDF las
      fuentes las pone FuentesConstancia.
    Todo se ubica en cm desde el borde de la hoja. En el PDF lo fijo se mide desde el margen de la página; con
    $muestra (vista previa en el navegador) la hoja es un bloque de 21 × 29,7 cm y lo fijo va absoluto en ella.
--}}
@php
    // Márgenes de la hoja (los del Word: 3 cm a la izquierda y 2,4 cm a la derecha) y dónde empieza el texto
    $arriba = 11.64;
    $izquierda = 3;
    // En el PDF lo fijo se ubica desde el margen; en la vista previa, desde el borde de la hoja
    $y = fn (float $cm) => round($muestra ? $cm : $cm - $arriba, 3) . 'cm';
    $x = fn (float $cm) => round($muestra ? $cm : $cm - $izquierda, 3) . 'cm';
    $fondo = public_path('assets-tramite/media/constancia/fondo.png');
    $carlito = public_path(App\Services\Tramite\FuentesConstancia::CARLITO);
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }} N°{{ $numero }}</title>
    <style>
        /* En el navegador, Carlito del proyecto; lo resaltado lo engruesa el navegador, como Word */
        @if ($muestra)
            @font-face {
                font-family: 'Carlito';
                src: url('{{ $carlito }}/Carlito-Regular.ttf');
            }

            @font-face {
                font-family: 'Carlito';
                font-weight: bold;
                font-style: italic;
                src: url('{{ $carlito }}/Carlito-BoldItalic.ttf');
            }
        @endif

        @page {
            margin: {{ $arriba }}cm 2.4cm 4.2cm {{ $izquierda }}cm;
        }

        body {
            margin: 0;
            font-family: Carlito, sans-serif;
            font-size: 12pt;
            line-height: 14.65pt;
            color: #000000;
        }

        p {
            margin: 0;
        }

        /* Lo resaltado: Word lo engrosa y le suma unos 0,02 em entre letras (0,21 pt en 12 pt) */
        strong {
            font-weight: bold;
            letter-spacing: 0.21pt;
        }

        /* Lo que va fijo en la hoja: el fondo, el título y el pie */
        /* Detrás del texto: es una hoja blanca entera */
        .fondo {
            position: fixed;
            z-index: -1;
            top: {{ $y(0) }};
            left: {{ $x(0) }};
            width: 21cm;
            height: 29.7cm;
        }

        .titulo {
            position: fixed;
            top: {{ $y(App\Services\Tramite\TituloConstancia::ARRIBA) }};
            left: {{ $x(App\Services\Tramite\TituloConstancia::IZQUIERDA) }};
            width: {{ App\Services\Tramite\TituloConstancia::ANCHO }}cm;
            height: {{ App\Services\Tramite\TituloConstancia::ALTO }}cm;
        }

        .linea {
            position: fixed;
            top: {{ $y(25.836) }};
            left: {{ $x(2.946) }};
            width: 15.69cm;
            border-top: 0.75pt solid #000000;
        }

        .pie {
            position: fixed;
            top: {{ $y(25.82) }};
            left: {{ $x(3) }};
            width: 15.6cm;
            text-align: center;
            font-family: Carlito, sans-serif;
            font-size: 8pt;
            font-style: italic;
            font-weight: bold;
            line-height: 11.23pt;
        }

        .pie a {
            color: #0563C1;
            text-decoration: underline;
        }

        /* «EL QUE SUSCRIBE…»: 14 pt con interlineado 1,15 y 10 pt después */
        .suscribe {
            font-size: 14pt;
            font-weight: bold;
            letter-spacing: 0.29pt;
            line-height: 19.65pt;
            text-align: justify;
        }

        .hace-constar {
            margin: 10pt 0 15.7pt;
            font-size: 13pt;
            font-weight: bold;
            letter-spacing: 0.25pt;
            line-height: 18.25pt;
            text-align: center;
        }

        /* El párrafo y «Se expide…»: 12 pt, interlineado sencillo y 14 pt entre párrafos */
        .texto {
            margin-top: 14pt;
            text-align: justify;
        }

        /* Un dato que falta: se nota antes de imprimir */
        .falta {
            font-weight: bold;
            color: #B42318;
        }

        .lugar {
            margin-top: 42pt;
            font-size: 13pt;
            line-height: 25.6pt;
            text-align: right;
        }

        /* Vista previa en el navegador: la hoja A4 */
        @if ($muestra)
            html {
                background: #E9EBEF;
            }
        @endif

        .muestra {
            position: relative;
            z-index: 0;
            width: 21cm;
            height: 29.7cm;
            margin: 0 auto;
            padding: {{ $arriba }}cm 2.4cm 0 {{ $izquierda }}cm;
            box-sizing: border-box;
            overflow: hidden;
            background: #FFFFFF;
        }

        .muestra .fondo,
        .muestra .titulo,
        .muestra .linea,
        .muestra .pie {
            position: absolute;
        }

        .firma-caja {
            width: 8cm;
            height: 2.4cm;
            margin: 0.8cm auto 0;
            border: 1px dashed #9AA3B5;
            border-radius: 6px;
            line-height: 2.4cm;
            text-align: center;
            font-family: Arial, sans-serif;
            font-size: 9pt;
            color: #5B6478;
        }

        .marca {
            position: absolute;
            top: 42%;
            left: 0;
            right: 0;
            text-align: center;
            font-family: Arial, sans-serif;
            font-size: 110pt;
            font-weight: bold;
            letter-spacing: 6pt;
            color: rgba(196, 21, 63, 0.07);
            transform: rotate(-35deg);
        }
    </style>
</head>

<body @if ($muestra) class="muestra" @endif>
    <img class="fondo" src="{{ $fondo }}" alt="">
    <img class="titulo" src="{{ $tituloImagen }}" alt="{{ $titulo }} N°{{ $numero }}">
    <div class="linea"></div>
    <div class="pie">
        Carretera F. Basadre Km. 6.200. - Pucallpa<br>
        Web: www.unu.edu.pe/posgrado<br>
        <a href="mailto:mesadepartes_epg@unu.edu.pe">mesadepartes_epg@unu.edu.pe</a>
    </div>

    @if ($muestra)
        <div class="marca">MUESTRA</div>
    @endif

    <p class="suscribe">{{ $suscribe }}</p>

    <p class="hace-constar">HACE CONSTAR QUE:</p>

    <p class="texto">{!! $parrafo !!}</p>

    <p class="texto">Se expide la presente constancia a solicitud {{ $interesado }} para los fines que estime convenientes.</p>

    <p class="lugar">{{ $fecha }}</p>

    @if ($muestra)
        <div class="firma-caja">Firma y sello del director</div>
    @endif
</body>

</html>
