<?php

namespace App\Console\Commands\Tramite;

use App\Services\Tramite\FuentesConstancia;
use App\Services\Tramite\TituloConstancia;
use Barryvdh\DomPDF\Facade\Pdf;
use FontLib\Font;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Deja lista en el servidor la constancia: el texto va en Carlito, que está en el proyecto, y el título en Impact,
 * de Microsoft, que no va en el repositorio. En Ubuntu:
 *
 *   sudo apt install ttf-mscorefonts-installer      # Impact (pide aceptar la licencia de Microsoft)
 *   sudo -u www-data php artisan tramite:fuentes
 *
 * Si el paquete no se puede instalar, --desde copia impact.ttf de una carpeta (traída de C:\Windows\Fonts).
 */
class InstalarFuentes extends Command
{
    protected $signature = 'tramite:fuentes
        {--desde= : Carpeta con impact.ttf, copiada de C:\Windows\Fonts, si no se instala con ttf-mscorefonts-installer}';

    protected $description = 'Revisa las fuentes de las constancias (Carlito e Impact) y las deja listas para dompdf';

    public function handle(FuentesConstancia $fuentes): int
    {
        $bien = true;
        if ($this->option('desde') !== null) {
            $bien = $this->copiar((string) $this->option('desde'));
            FuentesConstancia::releer();
        }

        $carlito = public_path(FuentesConstancia::CARLITO);
        $impact = $fuentes->buscarImpact();
        $this->newLine();
        $this->table(['Parte', 'Fuente', 'Archivo'], [
            ['El texto', '✓ Carlito', "{$carlito}/Carlito-Regular.ttf"],
            ['El pie', '✓ Carlito negrita cursiva', "{$carlito}/Carlito-BoldItalic.ttf"],
            ['El título', $impact !== null ? '✓ Impact' : '⚠ DejaVu Sans negrita, falta Impact', $impact ?? '—'],
        ]);

        $bien = $this->probar($fuentes) && $bien;

        if ($impact !== null) {
            $this->info('La constancia sale con el formato del Word.');
        } else {
            $this->warn('La constancia sale, pero el título no va en Impact como en el Word. Para instalarla en Ubuntu:');
            $this->line('  sudo apt install ttf-mscorefonts-installer');
            $this->line('  O copie impact.ttf de C:\Windows\Fonts al servidor y ejecute: php artisan tramite:fuentes --desde=CARPETA');
        }

        return $bien ? self::SUCCESS : self::FAILURE;
    }

    /** Copia impact.ttf de la carpeta a la de config('tramite.fuentes'), si de verdad es Impact. */
    private function copiar(string $desde): bool
    {
        if (! is_dir($desde)) {
            $this->error("No existe la carpeta {$desde}.");

            return false;
        }

        $archivos = array_filter(glob(rtrim($desde, '/').'/*') ?: [], fn (string $archivo) => is_file($archivo)
            && mb_strtolower(basename($archivo)) === FuentesConstancia::IMPACT);
        if ($archivos === []) {
            $this->error("En {$desde} no está ".FuentesConstancia::IMPACT.'.');

            return false;
        }

        $archivo = reset($archivos);
        // Que no se cuele otra fuente con el mismo nombre de archivo
        $nombre = self::nombreDeLaFuente($archivo);
        if ($nombre !== 'Impact') {
            $this->error("{$archivo} no es Impact".($nombre !== null ? " sino {$nombre}" : '').': no se copió.');

            return false;
        }

        $destino = rtrim((string) config('tramite.fuentes'), '/');
        File::ensureDirectoryExists($destino);
        if (! @copy($archivo, "{$destino}/".FuentesConstancia::IMPACT)) {
            $this->error("No se pudo copiar {$archivo} a {$destino}: revise los permisos.");

            return false;
        }
        $this->line("Copiada Impact a {$destino}/".FuentesConstancia::IMPACT);

        return true;
    }

    /** Que el servidor dibuje el título y que dompdf guarde sus copias de Carlito: así el primer PDF no espera. */
    private function probar(FuentesConstancia $fuentes): bool
    {
        $bien = true;

        if (! function_exists('imagettftext')) {
            $this->error('PHP no tiene GD con FreeType, que dibuja el título: sudo apt install php-gd');
            $bien = false;
        } else {
            try {
                TituloConstancia::png(['CONSTANCIA DE PRUEBA', 'N°X1'], $fuentes->impact());
            } catch (Throwable $error) {
                $this->error('No se pudo dibujar el título: '.$error->getMessage());
                $bien = false;
            }
        }

        $dompdf = Pdf::loadHTML('<p></p>')->getDomPDF();
        $carpeta = $dompdf->getOptions()->getFontDir();
        File::ensureDirectoryExists($carpeta);
        if (! is_writable($carpeta)) {
            $this->error("dompdf no puede escribir en {$carpeta}: dele permiso al usuario del servidor web.");

            return false;
        }

        try {
            $fuentes->preparar($dompdf);
        } catch (Throwable $error) {
            $this->error('dompdf no pudo cargar Carlito: '.$error->getMessage());
            $bien = false;
        }

        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->warn("Se ejecutó como root: si el servidor web no puede escribir en {$carpeta}, ejecútelo como su usuario: sudo -u www-data php artisan tramite:fuentes");
        }

        return $bien;
    }

    private static function nombreDeLaFuente(string $archivo): ?string
    {
        try {
            $fuente = Font::load($archivo);
            if (! $fuente) {
                return null;
            }
            $fuente->parse();
            $nombre = $fuente->getFontFullName();
            $fuente->close();

            return $nombre !== '' ? $nombre : null;
        } catch (Throwable) {
            return null;
        }
    }
}
