<?php

namespace App\Services\Tramite;

use App\Exceptions\Tramite\TramiteException;
use App\Models\Tramite\Firma;
use App\Models\Usuario;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Prepara la imagen de la firma de un responsable para sus informes: un PNG sin fondo, recortado al trazo.
 *
 * Todo se hace aquí con GD, sin enviar la firma a otro sitio (es un dato personal):
 *   1. lee el PNG o JPG subido (enderezado según su EXIF si es una foto) y lo reduce si es muy grande;
 *   2. si no trae transparencia y se pidió, quita el fondo claro: cada pixel se vuelve más transparente cuanto
 *      más se parece al papel de su alrededor (así una foto con sombra también sirve), y al borde del trazo se le
 *      quita el blanco para que no quede un halo;
 *   3. lo recorta al trazo con un margen y lo reduce a ANCHO_FINAL si es más ancho.
 * El resultado se guarda primero como temporal (firmas/tmp), para verlo antes de guardarlo; al guardar pasa a
 * firmas/ en el disco privado "tramite" y se registra en tramite_firma.
 */
final class FirmaImagen
{
    public const CARPETA = 'firmas';

    public const TEMPORALES = 'firmas/tmp';

    /** Medidas en pixeles que se aceptan del archivo subido, y el peso máximo en KB. */
    public const MINIMO_ANCHO = 600;

    public const MINIMO_ALTO = 200;

    public const MAXIMO_LADO = 5000;

    public const MAXIMO_KB = 2048;

    /** Desde este ancho del trazo ya recortado se ve nítida impresa; y desde esta proporción, es horizontal. */
    public const BUEN_ANCHO = 600;

    public const BUENA_PROPORCION = 1.6;

    /** Se trabaja con la imagen reducida a este lado mayor: una firma no necesita más, y así es rápido. */
    private const LADO_TRABAJO = 2000;

    private const ANCHO_FINAL = 1800;

    private const MARGEN = 16;

    private const ANCHO_VISTA = 900;

    /** Lado de las celdas en que se mide el papel de cada zona, y horas que se guarda un temporal sin usar. */
    private const CELDA = 32;

    private const HORAS_TEMPORAL = 24;

    /** Alfa de GD: 0 es opaco y 127 transparente. Desde VISIBLE se considera parte del trazo al recortar. */
    private const TRANSPARENTE = 127;

    private const VISIBLE = 96;

    /**
     * Prepara la firma desde el archivo subido y la deja como temporal.
     *
     * @return array{archivo: string, ancho: int, alto: int, tamano: int, fondo: string}
     *               fondo: 'transparente' (ya venía sin fondo), 'quitado' o 'conservado'
     *
     * @throws TramiteException si no se puede leer o no se encuentra el trazo
     */
    public function preparar(string $ruta, bool $quitarFondo): array
    {
        $this->limpiarTemporales();

        $imagen = $this->abrir($ruta);

        if ($this->vieneSinFondo($imagen)) {
            $fondo = 'transparente';
        } elseif ($quitarFondo) {
            $this->quitarFondo($imagen);
            $fondo = 'quitado';
        } else {
            $fondo = 'conservado';
        }

        $imagen = $this->reducir($this->recortar($imagen, $fondo === 'conservado'), self::ANCHO_FINAL);
        $png = $this->png($imagen, 9);
        $archivo = Str::uuid()->toString().'.png';
        $this->disco()->put(self::TEMPORALES.'/'.$archivo, $png);

        return [
            'archivo' => $archivo,
            'ancho' => imagesx($imagen),
            'alto' => imagesy($imagen),
            'tamano' => strlen($png),
            'fondo' => $fondo,
        ];
    }

    /** Nombre de un temporal hecho por preparar(): evita que se lea otro archivo del disco. */
    public static function esTemporal(?string $archivo): bool
    {
        return is_string($archivo) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.png$/', $archivo) === 1;
    }

    public function existeTemporal(?string $archivo): bool
    {
        return self::esTemporal($archivo) && $this->disco()->exists(self::TEMPORALES.'/'.$archivo);
    }

    /** Vista previa reducida de un temporal, como data URI: no necesita una ruta pública. */
    public function vistaPrevia(string $archivo): ?string
    {
        if (! $this->existeTemporal($archivo)) {
            return null;
        }

        $imagen = imagecreatefromstring($this->disco()->get(self::TEMPORALES.'/'.$archivo));
        imagealphablending($imagen, false);
        imagesavealpha($imagen, true);

        return 'data:image/png;base64,'.base64_encode($this->png($this->reducir($imagen, self::ANCHO_VISTA), 6));
    }

    public function descartar(?string $archivo): void
    {
        if (self::esTemporal($archivo)) {
            $this->disco()->delete(self::TEMPORALES.'/'.$archivo);
        }
    }

    /** Guarda el temporal como la firma de la persona y borra la que tenía. */
    public function guardar(string $archivo, Usuario $usuario, Usuario $cargadoPor): Firma
    {
        if (! $this->existeTemporal($archivo)) {
            throw new TramiteException('La imagen ya no está disponible. Vuelve a subirla.');
        }

        $destino = self::CARPETA.'/'.$usuario->id_usuario.'-'.Str::lower(Str::random(20)).'.png';
        $this->disco()->move(self::TEMPORALES.'/'.$archivo, $destino);
        [$ancho, $alto] = getimagesizefromstring($this->disco()->get($destino));
        $anterior = Firma::query()->where('id_usuario', $usuario->id_usuario)->value('ruta');

        try {
            $firma = Firma::query()->updateOrCreate(['id_usuario' => $usuario->id_usuario], [
                'ruta' => $destino,
                'ancho' => $ancho,
                'alto' => $alto,
                'tamano' => $this->disco()->size($destino),
                'cargado_por' => $cargadoPor->id_usuario,
            ]);
        } catch (\Throwable $e) {
            $this->disco()->delete($destino);

            throw $e;
        }

        if ($anterior && $anterior !== $destino) {
            $this->disco()->delete($anterior);
        }

        return $firma;
    }

    public function quitar(Firma $firma): void
    {
        $ruta = $firma->ruta;
        $firma->delete();
        $this->disco()->delete($ruta);
    }

    /* ------------------------------------------------------------------ Imagen */

    private function abrir(string $ruta): GdImage
    {
        $info = @getimagesize($ruta);

        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw new TramiteException('La imagen debe ser PNG o JPG.');
        }

        if (max($info[0], $info[1]) > self::MAXIMO_LADO) {
            throw new TramiteException('La imagen es demasiado grande: como mucho '.self::MAXIMO_LADO.' px por lado.');
        }

        $imagen = $info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($ruta) : @imagecreatefromjpeg($ruta);

        if (! $imagen) {
            throw new TramiteException('No se pudo leer la imagen. Prueba guardándola de nuevo como PNG o JPG.');
        }

        if ($info[2] === IMAGETYPE_JPEG) {
            $imagen = $this->enderezar($imagen, $ruta);
        }

        if (! imageistruecolor($imagen)) {
            imagepalettetotruecolor($imagen);
        }

        imagealphablending($imagen, false);
        imagesavealpha($imagen, true);

        return $this->reducir($imagen, self::LADO_TRABAJO, porLado: true);
    }

    /** Las fotos del celular guardan su giro en el EXIF. */
    private function enderezar(GdImage $imagen, string $ruta): GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($ruta) : false;

        return match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($imagen, 180, 0),
            6 => imagerotate($imagen, -90, 0),
            8 => imagerotate($imagen, 90, 0),
            default => $imagen,
        };
    }

    /**
     * Viene sin fondo si algo de ella es transparente (más del 2 %) y lo opaco no es sobre todo papel: un PNG con
     * un borde transparente alrededor de una hoja blanca todavía tiene fondo.
     */
    private function vieneSinFondo(GdImage $imagen): bool
    {
        [$ancho, $alto] = [imagesx($imagen), imagesy($imagen)];
        $paso = max(1, (int) floor(sqrt($ancho * $alto / 40000)));
        [$muestras, $transparentes, $claros] = [0, 0, 0];

        for ($y = 0; $y < $alto; $y += $paso) {
            for ($x = 0; $x < $ancho; $x += $paso) {
                $color = imagecolorat($imagen, $x, $y);
                $muestras++;

                if (($color >> 24 & 0x7F) > self::VISIBLE) {
                    $transparentes++;
                } elseif ($this->luminancia($color) > 200) {
                    $claros++;
                }
            }
        }

        return $transparentes > $muestras * 0.02 && $claros < $muestras * 0.25;
    }

    /**
     * El papel de cada zona es su valor claro (percentil 80 de su celda), suavizado entre celdas; la tinta, lo que
     * más se aleja de su papel (contraste). Entre ambos la opacidad sube de 0 a 1 en una rampa: lo que está cerca
     * del papel queda transparente, y lo que está cerca de la tinta, opaco.
     */
    private function quitarFondo(GdImage $imagen): void
    {
        [$ancho, $alto] = [imagesx($imagen), imagesy($imagen)];
        $papel = $this->mapaDelPapel($imagen);
        $contraste = $this->contraste($imagen, $papel);

        // Hasta transparenteHasta de diferencia con el papel es papel; desde opacoDesde, tinta
        $transparenteHasta = max(12, 0.18 * $contraste);
        $opacoDesde = max($transparenteHasta + 10, 0.6 * $contraste);

        for ($y = 0; $y < $alto; $y++) {
            for ($x = 0; $x < $ancho; $x++) {
                $color = imagecolorat($imagen, $x, $y);
                $fondo = imagecolorat($papel, $x, $y) & 0xFF;
                $diferencia = $fondo - $this->luminancia($color);

                if ($diferencia <= $transparenteHasta) {
                    imagesetpixel($imagen, $x, $y, self::TRANSPARENTE << 24);

                    continue;
                }

                // Se quita el papel del color observado: observado = opacidad · tinta + (1 - opacidad) · papel
                $opacidad = min(1, ($diferencia - $transparenteHasta) / ($opacoDesde - $transparenteHasta));
                $papelQueSeVe = (1 - $opacidad) * $fondo;
                $r = (int) max(0, min(255, round((($color >> 16 & 0xFF) - $papelQueSeVe) / $opacidad)));
                $g = (int) max(0, min(255, round((($color >> 8 & 0xFF) - $papelQueSeVe) / $opacidad)));
                $b = (int) max(0, min(255, round((($color & 0xFF) - $papelQueSeVe) / $opacidad)));
                $alfa = (int) round(self::TRANSPARENTE * (1 - $opacidad));
                imagesetpixel($imagen, $x, $y, $alfa << 24 | $r << 16 | $g << 8 | $b);
            }
        }
    }

    /**
     * Cuánto más oscura que su papel es la tinta: el percentil 99,9 de esa diferencia, contada en uno de cada cuatro
     * pixeles. Basta con que el trazo sea el 0,1 % de la imagen (una firma en la foto de una hoja entera).
     */
    private function contraste(GdImage $imagen, GdImage $papel): int
    {
        [$ancho, $alto] = [imagesx($imagen), imagesy($imagen)];
        $histograma = array_fill(0, 256, 0);
        $total = 0;

        for ($y = 0; $y < $alto; $y += 2) {
            for ($x = 0; $x < $ancho; $x += 2) {
                $histograma[max(0, (imagecolorat($papel, $x, $y) & 0xFF) - $this->luminancia(imagecolorat($imagen, $x, $y)))]++;
                $total++;
            }
        }

        $acumulado = 0;
        $contraste = 255;

        foreach ($histograma as $diferencia => $cantidad) {
            $acumulado += $cantidad;

            if ($acumulado >= $total * 0.999) {
                $contraste = $diferencia;
                break;
            }
        }

        if ($contraste < 40) {
            throw new TramiteException('No encontramos la firma en la imagen: el trazo se confunde con el papel. Prueba con una imagen con más luz o tinta más oscura.');
        }

        return $contraste;
    }

    /** Imagen del tamaño de la original con el gris del papel de cada zona. */
    private function mapaDelPapel(GdImage $imagen): GdImage
    {
        [$ancho, $alto] = [imagesx($imagen), imagesy($imagen)];
        $columnas = (int) ceil($ancho / self::CELDA);
        $filas = (int) ceil($alto / self::CELDA);
        $mapa = imagecreatetruecolor($columnas, $filas);

        for ($fila = 0; $fila < $filas; $fila++) {
            for ($columna = 0; $columna < $columnas; $columna++) {
                $valores = [];

                for ($y = $fila * self::CELDA; $y < min($alto, ($fila + 1) * self::CELDA); $y += 4) {
                    for ($x = $columna * self::CELDA; $x < min($ancho, ($columna + 1) * self::CELDA); $x += 4) {
                        $valores[] = $this->luminancia(imagecolorat($imagen, $x, $y));
                    }
                }

                sort($valores);
                $gris = (int) $valores[(int) floor((count($valores) - 1) * 0.8)];
                imagesetpixel($mapa, $columna, $fila, $gris << 16 | $gris << 8 | $gris);
            }
        }

        return imagescale($mapa, $ancho, $alto, IMG_BILINEAR_FIXED);
    }

    /**
     * Recorta al trazo, con un margen. Con fondo, el trazo es lo bastante más oscuro que su papel; sin él, lo
     * bastante opaco.
     */
    private function recortar(GdImage $imagen, bool $conFondo): GdImage
    {
        [$ancho, $alto] = [imagesx($imagen), imagesy($imagen)];
        $papel = $conFondo ? $this->mapaDelPapel($imagen) : null;
        $umbral = $papel ? max(25, 0.4 * $this->contraste($imagen, $papel)) : null;
        [$x1, $y1, $x2, $y2] = [$ancho, $alto, -1, -1];

        for ($y = 0; $y < $alto; $y++) {
            for ($x = 0; $x < $ancho; $x++) {
                $color = imagecolorat($imagen, $x, $y);
                $esTrazo = $papel
                    ? (imagecolorat($papel, $x, $y) & 0xFF) - $this->luminancia($color) > $umbral
                    : ($color >> 24 & 0x7F) < self::VISIBLE;

                if ($esTrazo) {
                    [$x1, $y1, $x2, $y2] = [min($x1, $x), min($y1, $y), max($x2, $x), max($y2, $y)];
                }
            }
        }

        if ($x2 < 0) {
            throw new TramiteException('No encontramos la firma en la imagen. Revisa que el trazo se vea completo y oscuro.');
        }

        $x1 = max(0, $x1 - self::MARGEN);
        $y1 = max(0, $y1 - self::MARGEN);
        $x2 = min($ancho - 1, $x2 + self::MARGEN);
        $y2 = min($alto - 1, $y2 + self::MARGEN);

        return imagecrop($imagen, ['x' => $x1, 'y' => $y1, 'width' => $x2 - $x1 + 1, 'height' => $y2 - $y1 + 1]);
    }

    /** Reduce la imagen si su ancho (o su lado mayor) pasa del máximo. Nunca la agranda. */
    private function reducir(GdImage $imagen, int $maximo, bool $porLado = false): GdImage
    {
        [$ancho, $alto] = [imagesx($imagen), imagesy($imagen)];
        $medida = $porLado ? max($ancho, $alto) : $ancho;

        if ($medida <= $maximo) {
            return $imagen;
        }

        $factor = $maximo / $medida;
        $nueva = imagecreatetruecolor(max(1, (int) round($ancho * $factor)), max(1, (int) round($alto * $factor)));
        imagealphablending($nueva, false);
        imagesavealpha($nueva, true);
        imagefill($nueva, 0, 0, self::TRANSPARENTE << 24);
        imagecopyresampled($nueva, $imagen, 0, 0, 0, 0, imagesx($nueva), imagesy($nueva), $ancho, $alto);

        return $nueva;
    }

    private function png(GdImage $imagen, int $compresion): string
    {
        imagesavealpha($imagen, true);
        ob_start();
        imagepng($imagen, null, $compresion);

        return (string) ob_get_clean();
    }

    /** Brillo de 0 (negro) a 255 (blanco). Lo transparente cuenta como papel blanco. */
    private function luminancia(int $color): int
    {
        if (($color >> 24 & 0x7F) > self::VISIBLE) {
            return 255;
        }

        return intdiv(($color >> 16 & 0xFF) * 299 + ($color >> 8 & 0xFF) * 587 + ($color & 0xFF) * 114, 1000);
    }

    /** Borra los temporales que nadie guardó. */
    private function limpiarTemporales(): void
    {
        $limite = now()->subHours(self::HORAS_TEMPORAL)->getTimestamp();

        foreach ($this->disco()->files(self::TEMPORALES) as $ruta) {
            if (self::esTemporal(basename($ruta)) && $this->disco()->lastModified($ruta) < $limite) {
                $this->disco()->delete($ruta);
            }
        }
    }

    private function disco(): Filesystem
    {
        return Storage::disk(AlmacenDocumentos::DISCO);
    }
}
