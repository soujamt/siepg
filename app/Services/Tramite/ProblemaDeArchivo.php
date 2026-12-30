<?php

namespace App\Services\Tramite;

use App\Models\Tramite\Requisito;
use Illuminate\Http\UploadedFile;

/**
 * Por qué no sirve el archivo que eligió el estudiante y cómo arreglarlo, para decírselo en su misma fila (x-tramite.archivo).
 *
 * Se revisa dos veces: al elegirlo, con el nombre y el peso que da el navegador, para que no espere a que suba uno que no sirve; y ya
 * subido, por su contenido. AlmacenDocumentos::validar lo comprueba otra vez al guardarlo.
 */
final class ProblemaDeArchivo
{
    private function __construct(
        /** "Pesa 7.2 MB y el máximo es 5 MB." */
        public readonly string $problema,
        /** "Vuelve a escanearlo en blanco y negro o a 150 ppp." */
        public readonly string $arreglo,
        /** Para la cuenta de lo que falta: "el récord académico pesa demasiado". */
        public readonly string $corto,
    ) {
    }

    /** Antes de subirlo. Null si, por lo que se ve, sirve. */
    public static function alElegirlo(Requisito $requisito, string $nombre, int $bytes): ?self
    {
        return self::revisar($requisito, strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) === 'pdf', $bytes);
    }

    /** Ya subido: que por dentro también sea un PDF. */
    public static function en(Requisito $requisito, mixed $archivo): ?self
    {
        if (! $archivo instanceof UploadedFile || ! $archivo->isValid()) {
            return self::noSubio();
        }

        $esPdf = strtolower($archivo->getClientOriginalExtension()) === 'pdf' && ($archivo->getSize() === 0 || $archivo->getMimeType() === 'application/pdf');

        return self::revisar($requisito, $esPdf, (int) $archivo->getSize());
    }

    public static function noSubio(): self
    {
        return new self('No se terminó de subir.', 'Revisa tu conexión y elígelo de nuevo.', 'no se terminó de subir');
    }

    /** @return array{archivo: string, problema: string, arreglo: string, corto: string} como lo guarda el componente de Livewire */
    public function deArchivo(string $nombre): array
    {
        return ['archivo' => mb_substr($nombre, 0, 255), 'problema' => $this->problema, 'arreglo' => $this->arreglo, 'corto' => $this->corto];
    }

    private static function revisar(Requisito $requisito, bool $esPdf, int $bytes): ?self
    {
        $maximo = $requisito->maximoEnBytes();

        return match (true) {
            ! $esPdf => new self('No es un PDF.', 'Guárdalo o escanéalo como PDF y elígelo de nuevo.', 'no es un PDF'),
            $bytes <= 0 => new self('Está vacío.', 'Ábrelo para comprobarlo y elige otro.', 'está vacío'),
            $bytes > $maximo => new self(self::pesa($bytes, $maximo), 'Vuelve a escanearlo en blanco y negro o a 150 ppp.', 'pesa demasiado'),
            default => null,
        };
    }

    /** "Pesa 7.2 MB y el máximo es 5 MB." */
    public static function pesa(int $bytes, int $maximo): string
    {
        [$pesa, $tope] = [AlmacenDocumentos::tamanoLegible($bytes), AlmacenDocumentos::tamanoLegible($maximo)];

        return $pesa === $tope ? "Pesa un poco más de {$tope}, que es el máximo." : "Pesa {$pesa} y el máximo es {$tope}.";
    }
}
