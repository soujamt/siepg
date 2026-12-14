<?php

namespace App\Models\Tramite;

use App\Models\AreaAdministrativo;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Área que participa en el trámite: Secretaría recibe y emite, Coordinación y Contabilidad evalúan,
 * Administración configura el módulo.
 *
 * Un usuario pertenece a un área si está asignado en tramite_area_usuario, o si es administrativo
 * de SIEPG del área vinculada (id_area_administrativo).
 *
 * Las áreas que evalúan tienen un responsable, que firma los informes del área aunque los genere otra persona
 * (acordado con la EPG el 11/12/2026). Su firma, si la tiene cargada, está en tramite_firma.
 */
class Area extends Model
{
    public const SECRETARIA = 'secretaria';

    public const COORDINACION = 'coordinacion';

    public const CONTABILIDAD = 'contabilidad';

    public const ADMINISTRACION = 'administracion';

    private const TIPO_TRABAJADOR_ADMINISTRATIVO = 3;

    /** Color (clase .tono-* de tramite.css) e ícono de cada área. Un área nueva va en gris. */
    private const ESTILOS = [
        self::SECRETARIA => ['tono-azul', 'file-detail'],
        self::COORDINACION => ['tono-morado', 'book-open'],
        self::CONTABILIDAD => ['tono-verde', 'calculator'],
        self::ADMINISTRACION => ['tono-gris', 'cog'],
    ];

    protected $table = 'tramite_area';

    protected $primaryKey = 'id_tramite_area';

    protected $fillable = [
        'codigo',
        'nombre',
        'evalua',
        'id_area_administrativo',
        'id_usuario_responsable',
        'activo',
    ];

    protected $casts = [
        'evalua' => 'boolean',
        'activo' => 'boolean',
    ];

    public function areaAdministrativo(): BelongsTo
    {
        return $this->belongsTo(AreaAdministrativo::class, 'id_area_administrativo', 'id_area_administrativo');
    }

    /** Usuarios asignados a mano, con su cargo. No incluye a quienes pertenecen por su área de SIEPG. */
    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(Usuario::class, 'tramite_area_usuario', 'id_tramite_area', 'id_usuario')
            ->withPivot('cargo')
            ->withTimestamps();
    }

    /** Quien firma los informes del área. Solo lo tienen las áreas que evalúan (puedeTenerResponsable). */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_responsable', 'id_usuario');
    }

    public function tipos(): BelongsToMany
    {
        return $this->belongsToMany(Tipo::class, 'tramite_tipo_area', 'id_tramite_area', 'id_tramite_tipo');
    }

    public function evaluaciones(): HasMany
    {
        return $this->hasMany(Evaluacion::class, 'id_tramite_area', 'id_tramite_area');
    }

    public function scopeActivas(Builder $query): void
    {
        $query->where('activo', true);
    }

    /** Áreas que se pueden elegir como evaluadoras de un tipo. */
    public function scopeEvaluadoras(Builder $query): void
    {
        $query->where('evalua', true);
    }

    /** Áreas activas a las que pertenece el usuario, por asignación o por su área de SIEPG. */
    public function scopeDelUsuario(Builder $query, Usuario $usuario): void
    {
        $idAreaSiepg = self::areaSiepgDe($usuario);

        $query->activas()->where(function (Builder $query) use ($usuario, $idAreaSiepg) {
            $query->whereHas('usuarios', fn (Builder $q) => $q->where('usuario.id_usuario', $usuario->id_usuario));

            if ($idAreaSiepg !== null) {
                $query->orWhere('id_area_administrativo', $idAreaSiepg);
            }
        });
    }

    /** Las áreas que evalúan emiten informes, y su responsable los firma. */
    public function puedeTenerResponsable(): bool
    {
        return $this->evalua;
    }

    public function tono(): string
    {
        return self::ESTILOS[$this->codigo][0] ?? 'tono-gris';
    }

    public function icono(): string
    {
        return self::ESTILOS[$this->codigo][1] ?? 'group';
    }

    public function tieneUsuario(Usuario $usuario): bool
    {
        return self::query()->delUsuario($usuario)->whereKey($this->getKey())->exists();
    }

    /**
     * Usuarios que pertenecen a esta área por su área administrativa de SIEPG, sin estar asignados a mano.
     * Sigue la misma regla que areaSiepgDe: administrativos activos con esa área.
     *
     * @return Collection<int, Usuario>
     */
    public function usuariosPorAreaSiepg(): Collection
    {
        if ($this->id_area_administrativo === null) {
            return new Collection();
        }

        $idAreaSiepg = (int) $this->id_area_administrativo;

        return Usuario::query()
            ->with('trabajador_tipo_trabajador.trabajador.administrativo')
            ->whereHas('trabajador_tipo_trabajador.trabajador.administrativo', fn (Builder $q) => $q->where('id_area_administrativo', $idAreaSiepg))
            ->get()
            ->filter(fn (Usuario $usuario) => self::areaSiepgDe($usuario) === $idAreaSiepg)
            ->values();
    }

    /** Cargo con que firma el usuario en esta área: el asignado, o el nombre del área si pertenece por SIEPG. */
    public function cargoDe(Usuario $usuario): string
    {
        $cargo = $this->usuarios()->where('usuario.id_usuario', $usuario->id_usuario)->value('cargo');

        return $cargo ?: $this->nombre;
    }

    /**
     * Área administrativa de SIEPG del usuario, si es un administrativo activo.
     * Sigue el mismo camino que el login de SIEPG: usuario → trabajador_tipo_trabajador → trabajador → administrativo.
     */
    public static function areaSiepgDe(Usuario $usuario): ?int
    {
        $trabajadorTipo = $usuario->trabajador_tipo_trabajador;

        if (! $trabajadorTipo
            || (int) $trabajadorTipo->id_tipo_trabajador !== self::TIPO_TRABAJADOR_ADMINISTRATIVO
            || (int) $trabajadorTipo->trabajador_tipo_trabajador_estado !== 1) {
            return null;
        }

        $administrativo = $trabajadorTipo->trabajador?->administrativo;

        return $administrativo && (int) $administrativo->administrativo_estado === 1
            ? (int) $administrativo->id_area_administrativo
            : null;
    }
}
