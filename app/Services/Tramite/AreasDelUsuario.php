<?php

namespace App\Services\Tramite;

use App\Models\Tramite\Area;
use App\Models\Usuario;
use Illuminate\Support\Collection;

/**
 * Áreas del módulo a las que pertenece cada usuario del personal, consultadas una vez por petición:
 * las políticas preguntan muchas veces en una misma página (un botón por expediente).
 *
 * Es scoped (ver TramiteServiceProvider): se vacía en cada petición y en cada trabajo de la cola.
 * La regla de pertenencia está en Area::scopeDelUsuario.
 */
class AreasDelUsuario
{
    /** @var array<int, Collection<string, Area>> */
    private array $areas = [];

    /** @return Collection<string, Area> áreas activas del usuario, por código */
    public function de(Usuario $usuario): Collection
    {
        return $this->areas[$usuario->getKey()] ??= Area::query()->delUsuario($usuario)->get()->keyBy('codigo');
    }

    public function perteneceA(Usuario $usuario, string ...$codigos): bool
    {
        return $this->de($usuario)->keys()->intersect($codigos)->isNotEmpty();
    }

    /** @return list<int> ids de las áreas evaluadoras del usuario */
    public function evaluadoras(Usuario $usuario): array
    {
        return $this->de($usuario)->where('evalua', true)->pluck('id_tramite_area')->values()->all();
    }
}
