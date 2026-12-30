{{--
    La constancia en chico, escrita en la página: así cambia mientras se edita su texto, sin parpadear. Lleva las medidas del PDF
    (tramite/pdf/constancia.blade.php): el título es texto estirado a 12 cm, como el WordArt del Word.

    Uso: <x-tramite.hoja :dice="$hoja" />
    dice  lo que devuelve ConstanciaPdf::ejemplo: título, número, quién suscribe, el párrafo, de quién es la solicitud y la fecha
--}}
@props(['dice'])
<div {{ $attributes->class(['tramite-hoja']) }} role="img"
    aria-label="La constancia con el formato de la Oficina de Posgrado y una estudiante de ejemplo: el título, el número, el texto, la fecha y el espacio para la firma del director">
    <img src="{{ asset('assets-tramite/media/constancia/fondo-vista.jpg') }}" width="840" height="1188" alt="">
    <div class="papel">
        <svg viewBox="0 0 210 297">
            <use href="#hoja-letras" class="sombra" x=".6" y=".6" />
            <g id="hoja-letras" class="letras">
                @foreach ($dice['titulo'] as $linea)
                    <text x="{{ $linea['centro'] }}" y="{{ $linea['base'] }}" textLength="{{ $linea['ancho'] }}" lengthAdjust="spacingAndGlyphs">{{ $linea['texto'] }}</text>
                @endforeach
            </g>
            <path d="M29.5 258.4h156.9" />
        </svg>
        <p class="suscribe">{{ $dice['suscribe'] }}</p>
        <p class="hace">HACE CONSTAR QUE:</p>
        <p>{!! $dice['parrafo'] !!}</p>
        <p>Se expide la presente constancia a solicitud {{ $dice['interesado'] }} para los fines que estime convenientes.</p>
        <p class="lugar">{{ $dice['fecha'] }}</p>
        <div class="pie">Carretera F. Basadre Km. 6.200. - Pucallpa<br>Web: www.unu.edu.pe/posgrado<br><u>mesadepartes_epg@unu.edu.pe</u></div>
    </div>
</div>
