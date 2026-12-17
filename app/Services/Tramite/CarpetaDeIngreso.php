<?php

namespace App\Services\Tramite;

use App\Exceptions\Tramite\TramiteException;
use App\Models\Programa;

/**
 * Documentos de la carpeta de ingreso que Coordinación puede pedir al observar el expediente, como en el informe de
 * la Escuela de Posgrado que dejó pendiente una constancia por «regularización de documentos de carpeta de ingreso».
 * El estudiante los trae en físico y responde la observación con un comentario.
 */
final class CarpetaDeIngreso
{
    /** Código => [nombre corto, para el historial; cómo se pide]. [GRADO] es bachiller o, en doctorado, maestro. */
    public const DOCUMENTOS = [
        'grado' => ['grado de [GRADO]', 'Copia del grado de [GRADO] de la universidad de origen'],
        'partida' => ['partida de nacimiento', 'Copia de la partida de nacimiento'],
        'sunedu' => ['registro de SUNEDU', 'Copia del registro de SUNEDU del grado de [GRADO]'],
        'cv' => ['currículum vitae', 'Currículum vitae'],
        'fotos' => ['fotos tamaño carné', 'Tres fotos tamaño carné'],
        'dni' => ['DNI ampliado', 'Copia ampliada del DNI'],
        'idioma' => ['certificado de idioma', 'Copia del certificado de idioma extranjero del Centro de Idiomas de la UNU'],
    ];

    /** Lo que encabeza la lista en la observación. */
    public const AVISO = 'Trae en físico a la Escuela de Posgrado estos documentos de tu carpeta de ingreso:';

    /** programa.programa_tipo de los doctorados, que piden el grado de maestro. */
    private const PROGRAMA_DOCTORADO = 2;

    /**
     * Los documentos, con el grado que pide el programa.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function documentos(?Programa $programa): array
    {
        $grado = (int) $programa?->programa_tipo === self::PROGRAMA_DOCTORADO ? 'maestro' : 'bachiller';

        return array_map(fn (array $documento) => str_replace('[GRADO]', $grado, $documento), self::DOCUMENTOS);
    }

    /**
     * La observación para el estudiante: lo que escribió Coordinación y, debajo, la lista de documentos que debe traer.
     *
     * @param  list<string>  $codigos
     *
     * @throws TramiteException si un código no es de la lista
     */
    public static function observacion(?string $texto, array $codigos, ?Programa $programa): string
    {
        $lista = self::elegidos($codigos, $programa);
        $partes = array_filter([
            trim((string) $texto),
            $lista ? self::AVISO."\n".implode("\n", array_map(fn (array $d) => '• '.$d[1].'.', $lista)) : '',
        ]);

        return implode("\n\n", $partes);
    }

    /** "grado de bachiller, partida de nacimiento y DNI ampliado", para el historial; vacío si no pidió ninguno. */
    public static function resumen(array $codigos, ?Programa $programa): string
    {
        $cortos = array_column(self::elegidos($codigos, $programa), 0);

        return count($cortos) > 1 ? implode(', ', array_slice($cortos, 0, -1)).' y '.end($cortos) : (string) ($cortos[0] ?? '');
    }

    /** @return list<array{0: string, 1: string}> en el orden de la lista, sin repetidos */
    private static function elegidos(array $codigos, ?Programa $programa): array
    {
        $documentos = self::documentos($programa);

        if ($desconocidos = array_diff($codigos, array_keys($documentos))) {
            throw new TramiteException('No se reconoce el documento «'.reset($desconocidos).'» de la carpeta de ingreso.');
        }

        return array_values(array_intersect_key($documentos, array_flip($codigos)));
    }
}
