<?php

namespace App\Services\Tramite;

use App\Models\Tramite\Area;
use App\Models\Usuario;
use Illuminate\Support\Collection;

/**
 * Las personas de cada área del trámite, dichas para la pantalla: su nombre, de dónde vienen en SIEPG y qué son en el área.
 * Quién pertenece a un área lo decide Area::scopeDelUsuario: los asignados en el módulo y los de su área administrativa de SIEPG.
 */
final class Equipo
{
    private const TIPO_DOCENTE = 1;

    private const TIPO_COORDINADOR = 2;

    private const TIPO_ADMINISTRATIVO = 3;

    /**
     * Quienes pertenecen al área, por asignación o por SIEPG: primero el responsable, luego por nombre.
     *
     * @return Collection<int, array{id: int, nombre: string, iniciales: string, correo: string, perfil: string, cargo: ?string, asignado: bool, porSiepg: bool, inactivo: bool, responsable: bool}>
     */
    public static function de(Area $area): Collection
    {
        $registrados = $area->usuarios->keyBy('id_usuario');
        // De quien viene de SIEPG solo se guardó su cargo: si allá lo cambiaron de área, ya no está en esta
        $asignados = $registrados->reject(fn (Usuario $usuario) => (bool) $usuario->pivot->por_siepg);
        $porSiepg = $area->usuariosPorAreaSiepg()
            ->load('trabajador_tipo_trabajador.trabajador.administrativo.area_administrativo')
            ->keyBy('id_usuario');

        return $asignados->union($porSiepg)
            ->map(fn (Usuario $usuario) => self::persona($usuario) + [
                'cargo' => $registrados->get($usuario->id_usuario)?->pivot->cargo,
                'asignado' => $asignados->has($usuario->id_usuario),
                'porSiepg' => $porSiepg->has($usuario->id_usuario),
                'inactivo' => (int) $usuario->usuario_estado === 0,
                'responsable' => (int) $area->id_usuario_responsable === (int) $usuario->id_usuario,
            ])
            ->sortBy([['responsable', 'desc'], fn (array $a, array $b) => strnatcasecmp($a['nombre'], $b['nombre'])])
            ->values();
    }

    /** Los que pueden entrar hoy: sin los usuarios inactivos de SIEPG. */
    public static function activos(string $codigoArea): Collection
    {
        $area = Area::query()->activas()->where('codigo', $codigoArea)
            ->with('usuarios.trabajador_tipo_trabajador.trabajador.administrativo.area_administrativo')
            ->first();

        return $area ? self::de($area)->where('inactivo', false)->values() : collect();
    }

    /** @return array{id: int, nombre: string, iniciales: string, correo: string, perfil: string} */
    public static function persona(Usuario $usuario): array
    {
        $trabajadorTipo = $usuario->trabajador_tipo_trabajador;
        $areaSiepg = $trabajadorTipo?->trabajador?->administrativo?->area_administrativo?->area_administrativo;
        $nombre = self::nombre($usuario);

        return [
            'id' => (int) $usuario->id_usuario,
            'nombre' => $nombre,
            'iniciales' => self::iniciales($nombre),
            'correo' => (string) $usuario->usuario_correo,
            'perfil' => match ((int) $trabajadorTipo?->id_tipo_trabajador) {
                self::TIPO_DOCENTE => 'Docente',
                self::TIPO_COORDINADOR => 'Coordinador de unidad',
                self::TIPO_ADMINISTRATIVO => 'Administrativo'.($areaSiepg ? ' · '.self::areaDeSiepg($areaSiepg) : ''),
                default => 'Sin trabajador asignado',
            },
        ];
    }

    /** "AREA DE SOPORTE INFORMATICO" → "Área de Soporte Informático" */
    public static function areaDeSiepg(string $nombre): string
    {
        return Texto::conTildes(Texto::titulo($nombre));
    }

    public static function nombre(Usuario $usuario): string
    {
        return Texto::titulo(Actor::personal($usuario)->nombre);
    }

    /** "Mg. Carmen Prueba Coordinación" → "CP" */
    private static function iniciales(string $nombre): string
    {
        $palabras = array_values(array_filter(preg_split('/\s+/u', $nombre) ?: [], fn (string $p) => ! str_ends_with($p, '.')));

        return mb_strtoupper(mb_substr($palabras[0] ?? '?', 0, 1).mb_substr($palabras[1] ?? '', 0, 1));
    }
}
