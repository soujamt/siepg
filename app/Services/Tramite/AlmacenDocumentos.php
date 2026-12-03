<?php

namespace App\Services\Tramite;

use App\Exceptions\Tramite\TramiteException;
use App\Models\Tramite\Documento;
use App\Models\Tramite\Requisito;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Guarda los PDF de los estudiantes en el disco privado "tramite".
 * Cada expediente tiene su carpeta (expedientes/{año}/{id único}) y cada archivo un nombre único,
 * así un reintento o una nueva versión nunca pisa otro archivo.
 */
class AlmacenDocumentos
{
    public const DISCO = 'tramite';

    public function nuevaCarpeta(int $anio): string
    {
        return "expedientes/{$anio}/".Str::lower((string) Str::ulid());
    }

    /** Comprueba que el archivo sea un PDF y no pase el tamaño del requisito. */
    public function validar(Requisito $requisito, mixed $archivo): void
    {
        if (! $archivo instanceof UploadedFile || ! $archivo->isValid()) {
            throw new TramiteException("{$requisito->nombre}: no se pudo leer el archivo. Vuelve a adjuntarlo.");
        }

        $esPdf = strtolower($archivo->getClientOriginalExtension()) === 'pdf'
            && $archivo->getMimeType() === 'application/pdf';

        if (! $esPdf) {
            throw new TramiteException("{$requisito->nombre}: debe ser un archivo PDF.");
        }

        if ($archivo->getSize() === 0) {
            throw new TramiteException("{$requisito->nombre}: el archivo está vacío.");
        }

        if ($archivo->getSize() > $requisito->tamano_max_kb * 1024) {
            throw new TramiteException("{$requisito->nombre}: el archivo pasa de ".self::tamanoLegible($requisito->tamano_max_kb * 1024).'.');
        }
    }

    /**
     * Valida y guarda el archivo en la carpeta. Devuelve las columnas para crear el Documento
     * (falta id_tramite_expediente y version, que pone quien lo crea).
     */
    public function guardar(string $carpeta, Requisito $requisito, UploadedFile $archivo): array
    {
        $this->validar($requisito, $archivo);

        $nombre = $requisito->codigo.'-'.Str::lower((string) Str::ulid()).'.pdf';
        $ruta = Storage::disk(self::DISCO)->putFileAs($carpeta, $archivo, $nombre);

        return [
            'id_tramite_requisito' => $requisito->id_tramite_requisito,
            'nombre_original' => mb_substr($archivo->getClientOriginalName(), 0, 255),
            'ruta' => $ruta,
            'mime' => 'application/pdf',
            'tamano' => $archivo->getSize(),
            'hash' => hash_file('sha256', $archivo->getRealPath()) ?: null,
        ];
    }

    /** Borra archivos ya guardados, por ejemplo si falló la transacción que los iba a registrar. */
    public function eliminar(array $rutas): void
    {
        if ($rutas !== []) {
            Storage::disk(self::DISCO)->delete($rutas);
        }
    }

    public function eliminarCarpeta(string $carpeta): void
    {
        Storage::disk(self::DISCO)->deleteDirectory($carpeta);
    }

    /** Respuesta para ver el PDF en el navegador. Quien la llama ya revisó los permisos. */
    public function ver(Documento $documento): StreamedResponse
    {
        return Storage::disk(self::DISCO)->response($documento->ruta, $documento->nombre_original, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public static function tamanoLegible(int $bytes): string
    {
        return $bytes < 1024 * 1024
            ? max(1, (int) round($bytes / 1024)).' KB'
            : rtrim(rtrim(number_format($bytes / 1024 / 1024, 1), '0'), '.').' MB';
    }
}
