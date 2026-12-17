<?php

namespace App\Services\Tramite;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/**
 * Las fuentes de la constancia. El Word de la Oficina de Posgrado usa Calibri Light, Calibri negrita cursiva e
 * Impact, de Microsoft, que no pueden ir en el repositorio, que es público:
 * - El texto y el pie van en Carlito (licencia OFL, en public/assets-tramite/fonts/carlito), que mide igual que
 *   Calibri: las líneas cortan en las mismas palabras que en el Word. La usan el PDF y la vista previa.
 * - El título va en Impact, que Ubuntu instala con ttf-mscorefonts-installer; o `php artisan tramite:fuentes
 *   --desde=CARPETA` copia impact.ttf a config('tramite.fuentes'). Sin ella sale en DejaVu Sans negrita, la de dompdf.
 */
class FuentesConstancia
{
    /** Carlito, en public para que también la use la vista previa en el navegador */
    public const CARLITO = 'assets-tramite/fonts/carlito';

    /** Impact como se llama en C:\Windows\Fonts y en Ubuntu (msttcorefonts/Impact.ttf) */
    public const IMPACT = 'impact.ttf';

    /** Las familias del CSS de la constancia: familia, peso, estilo y archivo de Carlito */
    private const TEXTO = [
        ['Carlito', 'normal', 'normal', 'Carlito-Regular.ttf'],
        // Lo resaltado: Word engrosa la Calibri Light con un trazo y LienzoConstancia hace lo mismo con Carlito
        ['Carlito', 'bold', 'normal', 'Carlito-Regular.ttf'],
        ['Carlito', 'bold', 'italic', 'Carlito-BoldItalic.ttf'],
    ];

    /** @var array{ruta: string}|null dónde está Impact ('' si no está), desde la primera vez que se busca */
    private static ?array $impact = null;

    /**
     * Le da a dompdf las fuentes y el lienzo que engrosa lo resaltado. Va después de cargar la vista y antes de
     * generar el PDF.
     */
    public function preparar(Dompdf $dompdf): void
    {
        $metricas = $dompdf->getFontMetrics();
        $opciones = $dompdf->getOptions();
        File::ensureDirectoryExists($opciones->getFontDir());
        $lienzo = new LienzoConstancia($dompdf->getPaperSize(), $dompdf->getPaperOrientation(), $dompdf);

        foreach (self::TEXTO as [$familia, $peso, $estilo, $archivo]) {
            $ruta = public_path(self::CARLITO."/{$archivo}");
            $tipo = $metricas->getType("{$peso} {$estilo}");
            $registrada = $opciones->getFontDir().'/'.self::nombreEnDompdf($familia, $tipo, $ruta);

            // dompdf vuelve a leer la fuente cada vez que se la dan: solo la primera vez, o si cambió de archivo
            if (($metricas->getFontFamilies()[mb_strtolower($familia)][$tipo] ?? null) !== $registrada || ! is_file("{$registrada}.ufm")) {
                // dompdf solo lee archivos dentro de su chroot
                $opciones->setChroot(array_values(array_unique([...$opciones->getChroot(), dirname($ruta)])));
                $metricas->registerFont(['family' => $familia, 'weight' => $peso, 'style' => $estilo], $ruta);
            }

            if ($peso === 'bold' && $estilo === 'normal') {
                $lienzo->engrosar($registrada);
            } elseif ($peso === 'normal') {
                // dompdf multiplica el interlineado por el alto de la letra (1,221 em en Carlito, como Calibri):
                // así el line-height del CSS es la distancia entre líneas, como en Word y en el navegador
                $opciones->setFontHeightRatio(1 / self::altoDeLetra("{$registrada}.ufm"));
            }
        }

        $dompdf->setCanvas($lienzo);
        $metricas->setCanvas($lienzo);
    }

    /** Impact para el título, o la negrita de dompdf si el servidor no la tiene. */
    public function impact(): string
    {
        return $this->buscarImpact() ?? (new Options())->getRootDir().'/lib/fonts/DejaVuSans-Bold.ttf';
    }

    /** Dónde está Impact: en config('tramite.fuentes') o en las carpetas de fuentes del sistema. */
    public function buscarImpact(): ?string
    {
        if (self::$impact === null) {
            self::$impact = ['ruta' => ''];
            foreach (array_filter([config('tramite.fuentes'), ...config('tramite.fuentes_del_sistema', [])]) as $carpeta) {
                // También una carpeta adentro: /usr/share/fonts/truetype/msttcorefonts
                foreach ([$carpeta, ...(glob(rtrim($carpeta, '/').'/*', GLOB_ONLYDIR) ?: [])] as $lugar) {
                    foreach (glob(rtrim($lugar, '/').'/*.[tT][tT][fF]') ?: [] as $archivo) {
                        if (mb_strtolower(basename($archivo)) === self::IMPACT) {
                            self::$impact = ['ruta' => $archivo];

                            break 3;
                        }
                    }
                }
            }
        }

        return self::$impact['ruta'] !== '' ? self::$impact['ruta'] : null;
    }

    /** Vuelve a buscar Impact: después de copiarla */
    public static function releer(): void
    {
        self::$impact = null;
    }

    /** Lo que dompdf toma como alto de la letra, en em (Cpdf::getFontHeight): 1,221 en Carlito */
    private static function altoDeLetra(string $metricas): float
    {
        $cabecera = (string) @file_get_contents($metricas, false, null, 0, 4096);
        $valor = fn (string $clave) => preg_match("/^{$clave}\\s+(-?\\d+)/m", $cabecera, $dato) ? (int) $dato[1] : null;

        return $valor('Ascender') !== null && $valor('Descender') !== null
            ? max(0.5, ($valor('Ascender') - $valor('Descender') + ($valor('FontHeightOffset') ?? 0)) / 1000)
            : 1.0;
    }

    /** El nombre que dompdf le da a la fuente en su carpeta (FontMetrics::registerFont) */
    private static function nombreEnDompdf(string $familia, string $tipo, string $ruta): string
    {
        $prefijo = preg_replace('/[^-_\w]+/', '', preg_replace('[\W]', '_', mb_strtolower($familia).'_'.$tipo));

        return "{$prefijo}_".md5($ruta);
    }
}
