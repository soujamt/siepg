<?php

namespace App\Services\Tramite;

/**
 * Texto de la constancia: el párrafo que va después de «HACE CONSTAR QUE:». Las cuatro constancias tienen el
 * formato de la de no adeudo (tramite/pdf/constancia.blade.php) y solo cambia este texto, que Administración
 * edita en cada tipo con los datos entre corchetes. Entre guiones bajos se subraya: _no adeuda_.
 *
 * [PROGRAMA] lleva su artículo, "la MAESTRÍA EN ..." o "el DOCTORADO EN ...": se escribe "de [PROGRAMA]" y,
 * si es doctorado, sale "del DOCTORADO EN ...". [O/A] es la letra según el estudiante: EGRESAD[O/A], matriculad[O/A].
 */
final class PlantillaConstancia
{
    /** Datos que se pueden poner: clave => [nombre para el editor, ejemplo]. */
    public const DATOS = [
        '[ESTUDIANTE]' => ['Apellidos y nombres', 'PRUEBA EJEMPLO, ANA LUCÍA'],
        '[CÓDIGO]' => ['Código de matrícula', '0000000000'],
        '[PROGRAMA]' => ['Programa', 'la MAESTRÍA EN GESTIÓN PÚBLICA'],
        '[EX ALUMNO/A]' => ['Ex alumno o ex alumna', 'ex alumna'],
        '[O/A]' => ['o / a según el estudiante', 'a'],
        '[SEMESTRE]' => ['Último semestre matriculado', '2026-I'],
        '[ADMISIÓN]' => ['Proceso de admisión', '2025-II'],
    ];

    private const UNIVERSIDAD = 'de la Escuela de Posgrado de la Universidad Nacional de Ucayali';

    /** Texto de cada tipo mientras Administración no lo cambie, por código del tipo. */
    public const PREDETERMINADAS = [
        'noadeudo' => '[ESTUDIANTE], con código de matrícula N° [CÓDIGO], [EX ALUMNO/A] de [PROGRAMA] '.self::UNIVERSIDAD
            .', _no adeuda_ a la Escuela de Posgrado por pensiones de enseñanza ni por otros conceptos.',
        'matricula' => '[ESTUDIANTE], con código de matrícula N° [CÓDIGO], es estudiante de [PROGRAMA] '.self::UNIVERSIDAD
            .' y se encuentra _matriculad[O/A]_ en el semestre académico [SEMESTRE].',
        'egresado' => '[ESTUDIANTE], con código de matrícula N° [CÓDIGO], ingresó a [PROGRAMA] '.self::UNIVERSIDAD
            .' en el proceso de admisión [ADMISIÓN] y ha culminado satisfactoriamente su plan de estudios, por lo que tiene la condición de _EGRESAD[O/A]_.',
        'estudios' => '[ESTUDIANTE], con código de matrícula N° [CÓDIGO], ha realizado _estudios_ en [PROGRAMA] '.self::UNIVERSIDAD
            .', habiendo ingresado en el proceso de admisión [ADMISIÓN].',
    ];

    /** Para un tipo nuevo. */
    public const GENERAL = '[ESTUDIANTE], con código de matrícula N° [CÓDIGO], es estudiante de [PROGRAMA] '.self::UNIVERSIDAD.'.';

    public static function predeterminada(?string $codigoTipo): string
    {
        return self::PREDETERMINADAS[$codigoTipo] ?? self::GENERAL;
    }

    /** Lo que está entre corchetes y no es un dato conocido: "[Programa]", "[DNI]". */
    public static function desconocidos(string $texto): array
    {
        preg_match_all('/\[[^\[\]\n]{1,40}\]/u', $texto, $encontrados);

        return array_values(array_unique(array_diff($encontrados[0], array_keys(self::DATOS))));
    }

    /**
     * El párrafo en HTML, con los datos del estudiante: el nombre y el programa en negrita. Escapa el texto y los datos.
     * Un dato que falta en SIEPG sale como "(semestre sin registrar)", para que Secretaría lo vea antes de imprimir.
     *
     * @param  array{estudiante: string, codigo: ?string, programa: array{nombre: string, articulo: string}, femenino: bool,
     *               semestre: ?string, admision: ?string}  $datos
     */
    public static function html(string $texto, array $datos): string
    {
        $o = $datos['femenino'] ? 'a' : 'o';
        $articulo = $datos['programa']['articulo'];
        $falta = fn (string $dato) => '<span class="falta">('.e($dato).' sin registrar)</span>';

        $html = e(trim($texto));

        // "de [PROGRAMA]" con doctorado: "del DOCTORADO EN ..."; "a [PROGRAMA]": "al DOCTORADO EN ..."
        if ($articulo === 'el') {
            $html = preg_replace('/\b(de|De|a|A) \[PROGRAMA\]/u', '$1l [PROGRAMA:SIN-ARTICULO]', $html);
        }

        $programa = '<strong>'.e($datos['programa']['nombre']).'</strong>';
        $valores = [
            '[ESTUDIANTE]' => '<strong>'.e($datos['estudiante']).'</strong>',
            '[CÓDIGO]' => filled($datos['codigo']) ? e($datos['codigo']) : $falta('código'),
            '[PROGRAMA:SIN-ARTICULO]' => $programa,
            '[PROGRAMA]' => ltrim(e($articulo).' '.$programa),
            '[EX ALUMNO/A]' => "ex alumn{$o}",
            '[SEMESTRE]' => filled($datos['semestre']) ? e($datos['semestre']) : $falta('semestre'),
            '[ADMISIÓN]' => filled($datos['admision']) ? e($datos['admision']) : $falta('admisión'),
        ];
        $html = strtr($html, $valores);

        // EGRESAD[O/A] → EGRESADA; matriculad[O/A] → matriculada
        $html = preg_replace_callback('/(\p{L}?)\[O\/A\]/u',
            fn ($m) => $m[1].($m[1] !== '' && mb_strtoupper($m[1]) === $m[1] ? mb_strtoupper($o) : $o), $html);

        // "N°" no queda solo al final de la línea
        $html = str_replace('N° ', 'N°&nbsp;', $html);

        return preg_replace('/_([^_\n]+)_/u', '<strong class="subrayado">$1</strong>', $html);
    }

    /** Los datos de ejemplo (una estudiante ficticia), para la vista previa del editor. */
    public static function ejemplo(): array
    {
        return [
            'estudiante' => self::DATOS['[ESTUDIANTE]'][1],
            'codigo' => self::DATOS['[CÓDIGO]'][1],
            'programa' => ['nombre' => 'MAESTRÍA EN GESTIÓN PÚBLICA', 'articulo' => 'la'],
            'femenino' => true,
            'semestre' => self::DATOS['[SEMESTRE]'][1],
            'admision' => self::DATOS['[ADMISIÓN]'][1],
        ];
    }
}
