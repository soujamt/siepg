<?php

namespace App\Services\Tramite;

use App\Models\Admitido;
use App\Models\CodigoEstudiante;
use App\Models\Persona;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * La lista de códigos de la Escuela (codigo_estudiante de SIEPG): el código de cada egresado, con su nombre. Los que ya se usaron para crear
 * una cuenta quedan inactivos, para que nadie más la cree con ellos.
 *
 * Los nombres se comparan sin fijarse en tildes, mayúsculas, espacios de más ni en qué va primero: la lista tiene los apellidos delante
 * y no siempre lleva las tildes.
 */
final class ListaDeCodigos
{
    /** Un código escrito a mano: los de la Escuela tienen casi siempre 10 números y letras. */
    public const FORMATO = '/^[0-9A-Za-z\-]{6,15}$/';

    public const MAL_ESCRITO = 'Son 6 números y letras o más, sin espacios. Si no estás seguro, déjalo en blanco.';

    /** codigo_estudiante_estado */
    private const LIBRE = 1;

    private const USADO = 0;

    /**
     * Los que están a nombre de esa persona y nadie ha usado. Solo se le muestran los suyos, nunca la lista.
     *
     * @return Collection<int, CodigoEstudiante>
     */
    public static function deNombre(string $paterno, string $materno, string $nombres): Collection
    {
        $nombre = self::normalizar("{$paterno} {$materno} {$nombres}");
        // Se busca por la palabra más larga de su apellido y después se compara el nombre completo
        $palabra = collect(preg_split('/\s+/u', trim($paterno), -1, PREG_SPLIT_NO_EMPTY))->sortByDesc(fn (string $p) => mb_strlen($p))->first();

        if ($nombre === '' || $palabra === null) {
            return collect();
        }

        return CodigoEstudiante::query()
            ->where('codigo_estudiante_estado', self::LIBRE)
            ->whereRaw('codigo_estudiante_nombre COLLATE utf8mb4_unicode_ci LIKE ?', ['%'.addcslashes($palabra, '%_\\').'%'])
            ->orderBy('codigo_estudiante')
            ->get()
            ->toBase()
            ->filter(fn (CodigoEstudiante $codigo) => self::normalizar($codigo->codigo_estudiante_nombre) === $nombre)
            ->values();
    }

    /** El de la lista, si está libre y a nombre de esa persona. */
    public static function suyo(?string $codigo, string $paterno, string $materno, string $nombres): ?CodigoEstudiante
    {
        return filled($codigo) ? self::deNombre($paterno, $materno, $nombres)->firstWhere('codigo_estudiante', $codigo) : null;
    }

    /** Lo que Secretaría tiene que saber de un código antes de darlo por bueno. */
    public static function comprobacion(?string $codigo, Persona $persona): string
    {
        $enLista = filled($codigo) ? CodigoEstudiante::query()->where('codigo_estudiante', $codigo)->first() : null;
        $conOtro = filled($codigo) && Admitido::query()->where('admitido_codigo', $codigo)->where('id_persona', '!=', $persona->id_persona)->exists();
        $nombre = self::normalizar("{$persona->apellido_paterno} {$persona->apellido_materno} {$persona->nombre}");

        return match (true) {
            blank($codigo) => 'No está en la lista de la Escuela, y no lo sabía',
            $conOtro => 'Ojo: en SIEPG es el código de otra persona',
            $enLista === null => 'No está en la lista de la Escuela',
            self::normalizar($enLista->codigo_estudiante_nombre) === $nombre => 'Está en la lista de la Escuela, a su nombre',
            default => 'Ojo: en la lista de la Escuela está a nombre de otra persona',
        };
    }

    public static function usar(?int $id): void
    {
        self::cambiar($id, self::USADO);
    }

    public static function liberar(?int $id): void
    {
        self::cambiar($id, self::LIBRE);
    }

    private static function cambiar(?int $id, int $estado): void
    {
        if ($id !== null) {
            CodigoEstudiante::query()->whereKey($id)->update(['codigo_estudiante_estado' => $estado]);
        }
    }

    /** "Nuñez  Rengifo, José" → "JOSE NUNEZ RENGIFO": sus palabras, sin tildes y en orden alfabético. */
    private static function normalizar(?string $nombre): string
    {
        $palabras = preg_split('/[^A-Z]+/', mb_strtoupper(Str::ascii((string) $nombre)), -1, PREG_SPLIT_NO_EMPTY);
        sort($palabras);

        return implode(' ', $palabras);
    }
}
