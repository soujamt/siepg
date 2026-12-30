<?php

namespace App\Services\Tramite;

use GdImage;
use RuntimeException;

/**
 * El título de la constancia como el WordArt del formato de la Oficina de Posgrado: Impact azul #0066CC con
 * borde celeste #99CCFF de 1,5 pt y sombra granate #990000 abajo y a la derecha, estirado para llenar
 * su cuadro: la línea más larga mide siempre 12 cm de ancho y las letras 1 cm de alto. Medido en el PDF que
 * exporta Word de las constancias de la Oficina.
 *
 * dompdf no estira letras ni les pone borde ni sombra: se dibuja con GD a 300 ppp y va como imagen.
 */
class TituloConstancia
{
    /** Dónde va la imagen en la hoja A4, en cm */
    public const IZQUIERDA = 4.3;

    public const ARRIBA = 6.6;

    public const ANCHO = 13.0;

    public const ALTO = 3.8;

    private const PPP = 300;

    /** El centro de las líneas y el ancho de la más larga, en cm desde el borde de la hoja */
    private const CENTRO = 10.795;

    private const ANCHO_LINEA = 12.0;

    /** Alto de la H y la línea de base de cada línea, en cm desde el borde de la hoja */
    private const ALTO_H = 1.005;

    private const BASES = [7.867, 10.187];

    /** En puntos: el borde va mitad afuera y mitad adentro de la letra */
    private const BORDE = 0.75;

    /** Word la pone a 2,83 pt en diagonal; en su PDF queda a 1,7 pt a la derecha y 1,7 pt abajo */
    private const SOMBRA = 1.7;

    private const CELESTE = [0x99, 0xCC, 0xFF];

    /** Lo que multiplica al celeste para dar el azul #0066CC */
    private const AZUL_SOBRE_CELESTE = [0, 128, 204];

    private const GRANATE = [0x99, 0x00, 0x00];

    /** Tamaño al que GD dibuja las letras antes de estirarlas */
    private const TAMANIO = 200;

    /**
     * La imagen PNG como data URI, para el PDF y para la vista previa en el navegador.
     *
     * @param  list<string>  $lineas  ["CONSTANCIA DE EGRESADO", "N°CE815"]
     */
    public static function uri(array $lineas, string $fuente): string
    {
        return 'data:image/png;base64,'.base64_encode(self::png($lineas, $fuente));
    }

    /**
     * Dónde va cada línea en la hoja y cuánto mide, en milímetros, para escribir el título en la página (x-tramite.hoja) sin
     * generar la imagen: sale de la misma cuenta, la más larga mide 12 cm y las demás se estiran igual.
     *
     * @param  list<string>  $lineas
     * @return list<array{texto: string, centro: float, base: float, ancho: float}>
     */
    public static function lineas(array $lineas, string $fuente): array
    {
        $anchos = array_map(function (string $linea) use ($fuente) {
            $caja = self::caja($linea, $fuente);

            return max(1, $caja['derecha'] - $caja['izquierda']);
        }, $lineas);

        return array_map(fn (string $linea, int $ancho, int $i) => [
            'texto' => $linea,
            'centro' => round(self::CENTRO * 10, 2),
            'base' => round(self::BASES[min($i, count(self::BASES) - 1)] * 10, 2),
            'ancho' => round(self::ANCHO_LINEA * 10 * $ancho / max($anchos), 1),
        ], $lineas, $anchos, array_keys($lineas));
    }

    /** @param  list<string>  $lineas */
    public static function png(array $lineas, string $fuente): string
    {
        $ancho = self::px(self::ANCHO);
        $alto = self::px(self::ALTO);

        $letras = self::letras($lineas, $fuente, $ancho, $alto);
        $radio = self::BORDE / 72 * self::PPP;
        $vecinos = [[0, 0]];
        for ($i = 0; $i < 16; $i++) {
            $vecinos[] = [(int) round($radio * cos($i * M_PI / 8)), (int) round($radio * sin($i * M_PI / 8))];
        }

        // Negro en la letra con su borde (la letra engordada), blanco afuera
        $negativo = self::copia($letras);
        imagefilter($negativo, IMG_FILTER_NEGATE);
        $engordada = self::multiplicar(self::copia($negativo), $negativo, $vecinos);

        // Blanco en la letra sin la mitad interior del borde (la letra adelgazada), negro afuera
        $adelgazada = self::multiplicar(self::copia($letras), $letras, $vecinos);

        $titulo = self::lienzo($ancho, $alto, [255, 255, 255]);

        // 1. La sombra: la letra con su borde, granate y corrida
        $sombra = self::copia($engordada);
        imagefilter($sombra, IMG_FILTER_COLORIZE, ...self::GRANATE);
        $corrida = (int) round(self::SOMBRA / 72 * self::PPP);
        self::multiplicar($titulo, $sombra, [[$corrida, $corrida]]);

        // 2. El borde: la letra engordada en celeste, encima de la sombra
        $borde = self::copia($engordada);
        imagefilter($borde, IMG_FILTER_COLORIZE, ...self::CELESTE);
        imagecolortransparent($borde, imagecolorallocate($borde, 255, 255, 255));
        imagecopy($titulo, $borde, 0, 0, 0, 0, $ancho, $alto);

        // 3. El relleno: lo de adentro pasa de celeste a azul
        $relleno = self::copia($adelgazada);
        imagefilter($relleno, IMG_FILTER_NEGATE);
        imagefilter($relleno, IMG_FILTER_COLORIZE, ...self::AZUL_SOBRE_CELESTE);
        self::multiplicar($titulo, $relleno, [[0, 0]]);

        ob_start();
        imagepng($titulo, null, 9);

        return (string) ob_get_clean();
    }

    /**
     * Las líneas en blanco sobre negro, en su lugar de la imagen: la línea más larga llena el ancho y todas
     * se estiran igual, como el WordArt de Word.
     *
     * @param  list<string>  $lineas
     */
    private static function letras(array $lineas, string $fuente, int $ancho, int $alto): GdImage
    {
        $altoH = self::caja('H', $fuente)['arriba'];
        $cajas = array_map(fn (string $linea) => self::caja($linea, $fuente), $lineas);
        $escalaY = self::px(self::ALTO_H) / -$altoH;
        $escalaX = self::px(self::ANCHO_LINEA) / max(array_map(fn (array $caja) => $caja['derecha'] - $caja['izquierda'], $cajas));

        $letras = self::lienzo($ancho, $alto, [0, 0, 0]);
        foreach ($lineas as $i => $linea) {
            $caja = $cajas[$i];
            $margen = 8;
            $anchoLinea = $caja['derecha'] - $caja['izquierda'] + 2 * $margen;
            $altoLinea = $caja['abajo'] - $caja['arriba'] + 2 * $margen;
            $base = $margen - $caja['arriba'];

            $suelta = self::lienzo($anchoLinea, $altoLinea, [0, 0, 0]);
            imagettftext($suelta, self::TAMANIO, 0, $margen - $caja['izquierda'], $base, imagecolorallocate($suelta, 255, 255, 255), $fuente, $linea);

            $x = self::px(self::CENTRO - self::IZQUIERDA) - ($caja['derecha'] - $caja['izquierda']) * $escalaX / 2 - $margen * $escalaX;
            $y = self::px(self::BASES[min($i, count(self::BASES) - 1)] - self::ARRIBA) - $base * $escalaY;
            imagecopyresampled($letras, $suelta, (int) round($x), (int) round($y), 0, 0, (int) round($anchoLinea * $escalaX), (int) round($altoLinea * $escalaY), $anchoLinea, $altoLinea);
        }

        return $letras;
    }

    /** @return array{izquierda: int, derecha: int, arriba: int, abajo: int} con la línea de base en 0 */
    private static function caja(string $texto, string $fuente): array
    {
        $caja = imagettfbbox(self::TAMANIO, 0, $fuente, $texto);
        if ($caja === false) {
            throw new RuntimeException("No se pudo leer la fuente del título: {$fuente}");
        }

        return [
            'izquierda' => min($caja[0], $caja[6]),
            'derecha' => max($caja[2], $caja[4]),
            'arriba' => min($caja[5], $caja[7]),
            'abajo' => max($caja[1], $caja[3]),
        ];
    }

    /**
     * Multiplica la imagen por la otra corrida a cada vecino: lo negro de la otra se extiende y lo blanco se
     * achica.
     *
     * @param  list<array{int, int}>  $vecinos
     */
    private static function multiplicar(GdImage $imagen, GdImage $otra, array $vecinos): GdImage
    {
        imagelayereffect($imagen, IMG_EFFECT_MULTIPLY);
        foreach ($vecinos as [$x, $y]) {
            imagecopy($imagen, $otra, $x, $y, 0, 0, imagesx($otra), imagesy($otra));
        }
        imagelayereffect($imagen, IMG_EFFECT_ALPHABLEND);

        return $imagen;
    }

    private static function copia(GdImage $imagen): GdImage
    {
        $copia = self::lienzo(imagesx($imagen), imagesy($imagen), [0, 0, 0]);
        imagecopy($copia, $imagen, 0, 0, 0, 0, imagesx($imagen), imagesy($imagen));

        return $copia;
    }

    /** @param  array{int, int, int}  $color */
    private static function lienzo(int $ancho, int $alto, array $color): GdImage
    {
        $imagen = imagecreatetruecolor($ancho, $alto);
        imagefill($imagen, 0, 0, imagecolorallocate($imagen, ...$color));

        return $imagen;
    }

    private static function px(float $cm): int
    {
        return (int) round($cm / 2.54 * self::PPP);
    }
}
