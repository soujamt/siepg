<?php

namespace App\Services\Tramite;

/**
 * Formato de los textos que vienen de SIEPG, que los guarda en mayúsculas.
 */
class Texto
{
    /**
     * "ANA MARÍA DE LOS RÍOS" → "Ana María de los Ríos". Las partículas van en minúscula salvo al inicio, y en los
     * programas, «con mención en» también: "Maestría en Gestión Pública con mención en Gestión de Proyectos".
     * Vacío si no hay texto.
     */
    public static function titulo(?string $texto): string
    {
        $titulo = mb_convert_case(mb_strtolower(trim((string) $texto)), MB_CASE_TITLE);
        $titulo = preg_replace('/(?<=\s)Con Mención(?=\s)/u', 'con mención', $titulo);

        return preg_replace_callback('/(?<=\s)(De|Del|La|Las|Los|Y|E|En|Para)(?=\s)/u', fn ($m) => mb_strtolower($m[1]), $titulo);
    }

    /** Palabras de los nombres de los programas que llevan tilde. Las que acaban en -ción, -sión, -logía o -gogía se reconocen solas. */
    private const CON_TILDE = [
        'maestria' => 'maestría', 'ingenieria' => 'ingeniería', 'auditoria' => 'auditoría', 'economia' => 'economía', 'filosofia' => 'filosofía',
        'publica' => 'pública', 'publico' => 'público', 'politica' => 'política', 'politicas' => 'políticas', 'agricola' => 'agrícola', 'agricolas' => 'agrícolas',
        'didactica' => 'didáctica', 'academica' => 'académica', 'juridica' => 'jurídica', 'juridicas' => 'jurídicas', 'informatica' => 'informática',
        'matematica' => 'matemática', 'matematicas' => 'matemáticas', 'estadistica' => 'estadística', 'logistica' => 'logística', 'clinica' => 'clínica',
        // Las áreas administrativas de SIEPG
        'area' => 'área', 'secretaria' => 'secretaría', 'tesoreria' => 'tesorería', 'asesoria' => 'asesoría', 'informatico' => 'informático', 'academico' => 'académico',
    ];

    /**
     * El nombre de un programa o de un área con sus tildes: SIEPG los guarda en mayúsculas y sin ellas.
     * "GESTION PUBLICA" → "GESTIÓN PÚBLICA" y "Gestion Publica" → "Gestión Pública". Lo que ya las lleva queda igual.
     */
    public static function conTildes(string $programa): string
    {
        return preg_replace_callback('/\p{L}+/u', function (array $m) {
            $palabra = mb_strtolower($m[0]);
            $con = self::CON_TILDE[$palabra] ?? preg_replace(['/([cs])ion$/u', '/(lo|go)gia(s?)$/u', '/tion$/u'], ['$1ión', '$1gía$2', 'tión'], $palabra);

            return match (true) {
                $con === $palabra => $m[0],
                $m[0] === mb_strtoupper($m[0]) => mb_strtoupper($con),
                $m[0] !== $palabra => mb_strtoupper(mb_substr($con, 0, 1)).mb_substr($con, 1),
                default => $con,
            };
        }, $programa);
    }

    /** "Ana Prueba" → "AP": la primera letra del primer nombre y la del primer apellido, para el avatar. */
    public static function iniciales(?string $nombreCorto): string
    {
        $palabras = preg_split('/\s+/u', trim((string) $nombreCorto), -1, PREG_SPLIT_NO_EMPTY);
        $letras = array_map(fn (string $palabra) => mb_substr($palabra, 0, 1), $palabras);

        return mb_strtoupper(implode('', count($letras) > 1 ? [$letras[0], end($letras)] : $letras));
    }

    /** La primera letra en minúscula: "Solicitud simple" → "solicitud simple". Para seguir una frase. */
    public static function minuscula(?string $texto): string
    {
        return mb_strtolower(mb_substr((string) $texto, 0, 1)).mb_substr((string) $texto, 1);
    }

    /** Lo que SIEPG guarda todo en mayúsculas, como se escribe: "CONSTANCIA DE EGRESADO" → "Constancia de egresado". Lo demás queda igual. */
    public static function legible(?string $texto): string
    {
        $texto = trim((string) $texto);
        $baja = mb_strtolower($texto);

        return $texto === mb_strtoupper($texto) ? mb_strtoupper(mb_substr($baja, 0, 1)).mb_substr($baja, 1) : $texto;
    }

    /** ["A"] → "A"; ["A", "B"] → "A y B"; ["A", "B", "C"] → "A, B y C". */
    public static function enumerar(iterable $elementos, string $conjuncion = 'y'): string
    {
        $elementos = array_values(is_array($elementos) ? $elementos : iterator_to_array($elementos));
        $ultimo = (string) array_pop($elementos);

        if ($elementos === []) {
            return $ultimo;
        }

        // «e» antes de una palabra que empieza con «i» o «hi»; un número romano (IV) se lee «cuatro»
        $une = $conjuncion === 'y' && preg_match('/^h?i(?!e)/iu', $ultimo) && ! preg_match('/^[IVXLC]+\b/u', $ultimo) ? 'e' : $conjuncion;

        return implode(', ', $elementos)." {$une} {$ultimo}";
    }

    /** "14/12/2026 09:42"; solo la fecha si $hora es false. */
    public static function cuando(?\DateTimeInterface $fecha, bool $hora = true): string
    {
        return $fecha?->format($hora ? 'd/m/Y H:i' : 'd/m/Y') ?? '—';
    }

    /**
     * El nombre de un documento con su artículo, para seguir una frase: "Récord académico" → "el récord académico"; con $posesivo
     * ("tu" o "su"), "tu récord académico". Los requisitos los nombra Administración, así que el género sale de su primera palabra.
     */
    public static function conArticulo(?string $nombre, ?string $posesivo = null): string
    {
        $nombre = trim((string) $nombre);
        [$femenino, $plural] = self::generoYNumero($nombre);
        $articulo = $posesivo ? $posesivo.($plural ? 's' : '') : ($femenino ? ($plural ? 'las' : 'la') : ($plural ? 'los' : 'el'));

        return $articulo.' '.self::minuscula($nombre);
    }

    /** La terminación de un participio que habla de esos documentos: "corregid".terminacion(["Solicitud simple"]) → "corregida". */
    public static function terminacion(array $nombres): string
    {
        $formas = array_map(fn (string $nombre) => self::generoYNumero($nombre), array_values($nombres));
        $femenino = $formas !== [] && array_filter($formas, fn (array $forma) => ! $forma[0]) === [];
        $plural = count($formas) > 1 || ($formas[0][1] ?? false);

        return ($femenino ? 'a' : 'o').($plural ? 's' : '');
    }

    private const EN_LETRAS = [1 => 'un', 2 => 'dos', 3 => 'tres', 4 => 'cuatro', 5 => 'cinco', 6 => 'seis', 7 => 'siete', 8 => 'ocho', 9 => 'nueve', 10 => 'diez'];

    /** "dos", "tres"…: hasta diez, en letras. */
    public static function numero(int $cantidad): string
    {
        return self::EN_LETRAS[$cantidad] ?? (string) $cantidad;
    }

    /** "un documento", "dos documentos"… */
    public static function cuantos(int $cantidad, string $singular, ?string $plural = null): string
    {
        return self::numero($cantidad).' '.($cantidad === 1 ? $singular : ($plural ?? $singular.'s'));
    }

    /** "el documento", "los dos documentos" o, si es solo una parte, "dos de los tres documentos". */
    public static function parte(int $cuantos, int $total, string $singular): string
    {
        $todos = 'los '.self::cuantos($total, $singular);

        return match (true) {
            $cuantos < $total => ($cuantos === 1 ? 'uno' : self::numero($cuantos))." de {$todos}",
            $total === 1 => "el {$singular}",
            default => $todos,
        };
    }

    private const DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

    /** Para decirla en una frase: "hoy a las 11:20", "el martes 15/12" o, si es de otro año, "el martes 15/12/2025". */
    public static function elDia(\Carbon\CarbonInterface $fecha): string
    {
        return $fecha->isToday()
            ? 'hoy a las '.$fecha->format('H:i')
            : 'el '.self::DIAS[$fecha->dayOfWeek].' '.$fecha->format($fecha->isCurrentYear() ? 'd/m' : 'd/m/Y');
    }

    /** "S/ 2,450.00" */
    public static function soles(float|string|null $monto): string
    {
        return 'S/ '.number_format((float) $monto, 2);
    }

    /** @return array{0: bool, 1: bool} si es femenino y si es plural, según la primera palabra */
    private static function generoYNumero(string $nombre): array
    {
        $palabra = mb_strtolower((string) strtok($nombre, ' '));
        $plural = (bool) preg_match('/([aeo]|[^aeiouáéíóú])s$/u', $palabra);
        $singular = $plural ? preg_replace('/s$/u', '', $palabra) : $palabra;
        $masculinas = '/^(diploma|programa|esquema|mapa|tema|idioma)$/u';
        $femeninas = '/(a|[cs]i[oó]n(e)?|dad(e)?|tud(e)?|umbre|foto|tesis)$/u';

        return [! preg_match($masculinas, $singular) && preg_match($femeninas, $singular), $plural];
    }
}
