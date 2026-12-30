<?php

namespace App\Services\Tramite;

use App\Exceptions\Tramite\TramiteException;
use Illuminate\Support\Carbon;

/**
 * Texto de la constancia: el párrafo que va después de «HACE CONSTAR QUE:». Las constancias tienen el formato de
 * la Oficina de Posgrado (tramite/pdf/constancia.blade.php) y solo cambia este texto, que Administración edita en
 * cada tipo con los datos entre corchetes. Entre guiones bajos va en negrita: _no registra deuda pendiente_.
 *
 * [PROGRAMA] lleva su artículo, "la MAESTRÍA EN ..." o "el DOCTORADO EN ...": se escribe "de [PROGRAMA]" y,
 * si es doctorado, sale "del DOCTORADO EN ...". [O/A] es la letra según el estudiante: egresad[O/A], identificad[O/A].
 * Los de A_MANO no están en SIEPG: Secretaría los toma del récord académico al generar la constancia.
 */
final class PlantillaConstancia
{
    /** Datos que se pueden poner: clave => [nombre para el editor, ejemplo]. */
    public const DATOS = [
        '[EL SR./LA SRA.]' => ['El Sr. o la Sra.', 'la Sra.'],
        '[ESTUDIANTE]' => ['Apellidos y nombres', 'PRUEBA EJEMPLO, ANA LUCÍA'],
        '[CÓDIGO]' => ['Código de matrícula', '0000000000'],
        '[PROGRAMA]' => ['Programa, con su artículo', 'la MAESTRÍA EN GESTIÓN PÚBLICA'],
        '[O/A]' => ['La letra según el estudiante: egresad[O/A]', 'a'],
        '[EX ALUMNO/A]' => ['Ex alumno o ex alumna', 'ex alumna'],
        '[SEMESTRE]' => ['Último semestre matriculado', '2026-I'],
        '[ADMISIÓN]' => ['Proceso de admisión', '2025-II'],
        '[INFORME]' => ['N.° del informe de Contabilidad', '001-2026-ABC'],
        '[FECHA DE MATRÍCULA]' => ['Fecha de matrícula, la escribe Secretaría', '27 de junio del 2026'],
        '[FECHA DE EGRESO]' => ['Fecha de egreso, la escribe Secretaría', '04 de agosto del 2026'],
        '[CICLO]' => ['Ciclo que cursa, lo escribe Secretaría', 'III'],
    ];

    /**
     * Lo que Secretaría escribe al generar la constancia, mirando el récord académico, si el texto lo lleva:
     * clave en tramite_constancia.datos => [dato, nombre en el formulario].
     */
    public const A_MANO = [
        'fecha_matricula' => ['[FECHA DE MATRÍCULA]', 'Fecha de matrícula'],
        'fecha_egreso' => ['[FECHA DE EGRESO]', 'Fecha de egreso'],
        'ciclo' => ['[CICLO]', 'Ciclo que cursa'],
    ];

    /** Los ciclos que se pueden poner en [CICLO]. */
    public const CICLOS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /** Desde cuándo puede ser una fecha del récord. */
    private const PRIMER_ANIO = 1990;

    private const QUIEN = '_[ESTUDIANTE], identificad[O/A] con código de matrícula N.° [CÓDIGO]_';

    private const UNIVERSIDAD = 'de la Escuela de Posgrado de la Universidad Nacional de Ucayali';

    private const RECORD = '_Récord Académico emitido por la Dirección de Registro y Asuntos Académicos_';

    /** Texto de cada tipo mientras Administración no lo cambie, por código del tipo: el de la Oficina de Posgrado. */
    public const PREDETERMINADAS = [
        'noadeudo' => 'Que [EL SR./LA SRA.] '.self::QUIEN.', egresad[O/A] de [PROGRAMA] '.self::UNIVERSIDAD
            .', _no registra deuda pendiente_ con esta Escuela de Posgrado, conforme a lo informado mediante el _INFORME N.° [INFORME]_.',
        'matricula' => 'Que [EL SR./LA SRA.] '.self::QUIEN.', estudiante de [PROGRAMA] '.self::UNIVERSIDAD
            .', se ha matriculado satisfactoriamente el [FECHA DE MATRÍCULA], conforme a lo informado mediante el '.self::RECORD.'.',
        'egresado' => 'Que [EL SR./LA SRA.] '.self::QUIEN.', egresad[O/A] de [PROGRAMA] '.self::UNIVERSIDAD
            .', ha culminado sus estudios satisfactoriamente el [FECHA DE EGRESO], conforme a lo informado mediante el '.self::RECORD.'.',
        'estudios' => 'Que [EL SR./LA SRA.] '.self::QUIEN.', estudiante de [PROGRAMA] '.self::UNIVERSIDAD
            .', se encuentra cursando el [CICLO] ciclo académico correspondiente, conforme a la información consignada en el '.self::RECORD.'.',
    ];

    /** Para un tipo nuevo. */
    public const GENERAL = 'Que [EL SR./LA SRA.] '.self::QUIEN.', es estudiante de [PROGRAMA] '.self::UNIVERSIDAD.'.';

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

    /** Las claves de A_MANO que lleva el texto, en su orden: lo que Secretaría debe escribir. */
    public static function aMano(string $texto): array
    {
        return array_keys(array_filter(self::A_MANO, fn (array $dato) => str_contains($texto, $dato[0])));
    }

    /**
     * Revisa lo que escribió Secretaría para el texto y devuelve solo lo que el texto lleva, limpio: las fechas como
     * "2026-08-04" (desde 1990 y no después de hoy) y el ciclo en romanos.
     *
     * @param  array<string, mixed>  $aMano
     * @return array<string, string>
     *
     * @throws TramiteException si falta un dato o no es válido
     */
    public static function revisarAMano(string $texto, array $aMano): array
    {
        $limpio = [];

        foreach (self::aMano($texto) as $clave) {
            $valor = trim((string) ($aMano[$clave] ?? ''));
            $nombre = mb_strtolower(self::A_MANO[$clave][1]);

            if ($valor === '') {
                throw new TramiteException($clave === 'ciclo'
                    ? 'Elige el ciclo que cursa: tómalo del récord académico.'
                    : "Falta la {$nombre}: tómala del récord académico.");
            }

            if ($clave === 'ciclo') {
                if (! in_array(mb_strtoupper($valor), self::CICLOS, true)) {
                    throw new TramiteException('Elige el ciclo que cursa, del I al XII.');
                }
                $limpio[$clave] = mb_strtoupper($valor);

                continue;
            }

            $fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) ? rescue(fn () => Carbon::createFromFormat('!Y-m-d', $valor), null, false) : null;

            if ($fecha === null || $fecha->format('Y-m-d') !== $valor || $fecha->year < self::PRIMER_ANIO || $fecha->isAfter(today())) {
                throw new TramiteException("La {$nombre} no es válida: debe ser una fecha desde ".self::PRIMER_ANIO.' y no posterior a hoy.');
            }
            $limpio[$clave] = $valor;
        }

        return $limpio;
    }

    /**
     * El párrafo en HTML, con los datos del estudiante: el nombre y el programa en negrita. Escapa el texto y los datos.
     * Un dato que falta sale como "(semestre sin registrar)", para que Secretaría lo vea antes de imprimir.
     *
     * @param  array{estudiante: string, codigo: ?string, programa: array{nombre: string, articulo: string}, femenino: bool,
     *               semestre: ?string, admision: ?string, informe?: ?string, fecha_matricula?: ?string,
     *               fecha_egreso?: ?string, ciclo?: ?string}  $datos  las fechas ya escritas: "27 de junio del 2026"
     */
    public static function html(string $texto, array $datos): string
    {
        $o = $datos['femenino'] ? 'a' : 'o';
        $articulo = $datos['programa']['articulo'];
        $dato = fn (string $clave, string $nombre) => filled($datos[$clave] ?? null)
            ? e($datos[$clave])
            : '<span class="falta">('.e($nombre).' sin registrar)</span>';

        $html = e(trim($texto));

        // "de [PROGRAMA]" con doctorado: "del DOCTORADO EN ..."; "a [PROGRAMA]": "al DOCTORADO EN ..."
        if ($articulo === 'el') {
            $html = preg_replace('/\b(de|De|a|A) \[PROGRAMA\]/u', '$1l [PROGRAMA:SIN-ARTICULO]', $html);
        }

        $programa = '<strong>'.e($datos['programa']['nombre']).'</strong>';
        $valores = [
            '[EL SR./LA SRA.]' => $datos['femenino'] ? 'la Sra.' : 'el Sr.',
            '[ESTUDIANTE]' => '<strong>'.e($datos['estudiante']).'</strong>',
            '[CÓDIGO]' => $dato('codigo', 'código'),
            '[PROGRAMA:SIN-ARTICULO]' => $programa,
            '[PROGRAMA]' => ltrim(e($articulo).' '.$programa),
            '[EX ALUMNO/A]' => "ex alumn{$o}",
            '[SEMESTRE]' => $dato('semestre', 'semestre'),
            '[ADMISIÓN]' => $dato('admision', 'admisión'),
            '[INFORME]' => $dato('informe', 'informe de Contabilidad'),
            '[FECHA DE MATRÍCULA]' => $dato('fecha_matricula', 'fecha de matrícula'),
            '[FECHA DE EGRESO]' => $dato('fecha_egreso', 'fecha de egreso'),
            '[CICLO]' => $dato('ciclo', 'ciclo'),
        ];
        $html = strtr($html, $valores);

        // EGRESAD[O/A] → EGRESADA; identificad[O/A] → identificada
        $html = preg_replace_callback('/(\p{L}?)\[O\/A\]/u',
            fn ($m) => $m[1].($m[1] !== '' && mb_strtoupper($m[1]) === $m[1] ? mb_strtoupper($o) : $o), $html);

        $html = preg_replace('/_([^_\n]+)_/u', '<strong>$1</strong>', $html);

        // Una sola negrita por tramo, sin negritas adentro: dompdf justifica mal la línea con más etiquetas
        $nivel = 0;
        $html = preg_replace_callback('#</?strong>#', function (array $etiqueta) use (&$nivel) {
            return $etiqueta[0] === '<strong>' ? ($nivel++ === 0 ? '<strong>' : '') : (--$nivel === 0 ? '</strong>' : '');
        }, $html);

        return str_replace('</strong><strong>', '', $html);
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
            'informe' => self::DATOS['[INFORME]'][1],
            'fecha_matricula' => self::DATOS['[FECHA DE MATRÍCULA]'][1],
            'fecha_egreso' => self::DATOS['[FECHA DE EGRESO]'][1],
            'ciclo' => self::DATOS['[CICLO]'][1],
        ];
    }
}
