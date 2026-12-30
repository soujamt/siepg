<?php

namespace App\Services\Tramite;

use App\Models\Programa;
use App\Models\Tramite\Expediente;
use Collator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Los programas de la Escuela, para que quien estudió antes de SIEPG diga cuál llevó y en qué año ingresó.
 *
 * SIEPG tiene uno por cada modalidad; aquí salen una sola vez, por su nombre, y al guardarlo se elige el que tuvo ingreso ese año. Si no
 * está en la lista, Administración lo agrega en SIEPG y Secretaría lo completa antes de recibir la solicitud.
 */
final class ProgramasDeLaEscuela
{
    /** Desde cuándo tiene SIEPG los ingresos de la Escuela. */
    public const DESDE = 2010;

    /** Lo que vale «Antes de 2010» en los formularios. */
    public const ANTES = 'antes';

    /** @return array<int, string> el primero con ese nombre => "Maestría en Gestión Pública, mención Gestión de Proyectos" */
    public static function nombres(): array
    {
        $nombres = self::porNombre()->mapWithKeys(fn (Collection $iguales, string $nombre) => [$iguales->first()->id_programa => $nombre])->all();
        $orden = class_exists(Collator::class) ? new Collator('es') : null;
        uasort($nombres, fn (string $a, string $b) => $orden ? $orden->compare($a, $b) : strcasecmp($a, $b));

        return $nombres;
    }

    /** @return array<string, string> "2026" => "2026", …, "antes" => "Antes de 2010" */
    public static function ingresos(): array
    {
        $anios = array_map('strval', range((int) now()->year, self::DESDE));

        return array_combine($anios, $anios) + [self::ANTES => 'Antes de '.self::DESDE];
    }

    /** El año elegido, para guardarlo; null si fue antes de 2010. */
    public static function anio(string $ingreso): ?int
    {
        return $ingreso === self::ANTES || $ingreso === '' ? null : (int) $ingreso;
    }

    /**
     * De los que se llaman como el elegido, el que tuvo ingreso ese año; si ninguno, el primero. Null si no existe.
     */
    public static function elegido(int|string|null $id, ?int $anio): ?Programa
    {
        $iguales = self::porNombre()->first(fn (Collection $programas) => $programas->contains('id_programa', (int) $id));

        if ($iguales === null) {
            return null;
        }

        $conIngreso = $anio === null ? collect() : DB::table('programa_proceso as pp')
            ->join('programa_plan as pl', 'pl.id_programa_plan', '=', 'pp.id_programa_plan')
            ->join('admision as a', 'a.id_admision', '=', 'pp.id_admision')
            ->whereIn('pl.id_programa', $iguales->pluck('id_programa'))
            ->where('a.admision_año', $anio)
            ->orderBy('pl.id_programa')
            ->pluck('pl.id_programa');

        return $iguales->firstWhere('id_programa', $conIngreso->first()) ?? $iguales->first();
    }

    /** El que se muestra en la lista por uno guardado: el primero de los que se llaman igual. */
    public static function enLaLista(?int $id): ?int
    {
        return $id === null ? null : self::porNombre()->first(fn (Collection $programas) => $programas->contains('id_programa', $id))?->first()->id_programa;
    }

    /** ¿Son el mismo programa, aunque uno sea presencial y el otro a distancia? */
    public static function mismo(?int $uno, ?int $otro): bool
    {
        return $uno !== null && $otro !== null && self::enLaLista($uno) === self::enLaLista($otro);
    }

    /** @return Collection<string, Collection<int, Programa>> nombre => los que se llaman así */
    private static function porNombre(): Collection
    {
        return Programa::query()->orderBy('id_programa')->get()->toBase()
            ->groupBy(fn (Programa $programa) => Expediente::formatearPrograma($programa));
    }
}
