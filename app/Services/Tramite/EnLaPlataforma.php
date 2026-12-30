<?php

namespace App\Services\Tramite;

use App\Models\Admitido;
use App\Models\Persona;
use App\Models\Tramite\Tipo;
use App\Models\UsuarioEstudiante;
use Illuminate\Support\Collection;

/**
 * Las páginas de SIEPG en la Plataforma, para quien llega por sus trámites. Se hicieron para quien postuló o ingresó: de su inscripción o de
 * su admisión sacan el programa, el menú y la carpeta de sus archivos. Una cuenta nueva (RegistroDeCuenta) no tiene ninguna de las dos.
 */
final class EnLaPlataforma
{
    /** La carpeta de Posgrado/ donde van su foto y sus vouchers, en lugar de la de su proceso de admisión. */
    public const CARPETA = 'TRAMITES';

    /** En la sesión: está pidiendo la constancia de un programa que llevó antes (NuevaSolicitud) y que todavía no agrega. */
    public const AGREGA = 'tramite.agrega-programa';

    /** Creó su cuenta para sus trámites: ni postuló ni ingresó por SIEPG. */
    public static function soloTramites(Persona $persona): bool
    {
        return $persona->admitido()->doesntExist() && $persona->inscripcion()->doesntExist();
    }

    /** La página con la que empieza: la de sus trámites, si no tiene otra cosa que ver en la Plataforma. */
    public static function inicio(UsuarioEstudiante $usuario): string
    {
        return route(self::soloTramites($usuario->persona) ? 'tramite.estudiante.inicio' : 'plataforma.inicio');
    }

    /**
     * Los conceptos que puede pagar en «Mis pagos» quien no tiene una matrícula que gestionar (su cuenta es nueva, se retiró o agrega un
     * programa que llevó antes): los de las constancias que se pueden pedir. Ninguno, si solo postuló. Null para los demás, que pagan como
     * siempre.
     *
     * @return Collection<int, int>|null
     */
    public static function conceptos(int $idPersona, ?Admitido $admitido): ?Collection
    {
        if ((int) $admitido?->admitido_estado === 1) {
            return null;
        }

        return session()->has(self::AGREGA) || Estudios::dePersona($idPersona)->isNotEmpty()
            ? Tipo::query()->disponibles()->pluck('id_concepto_pago')
            : collect();
    }
}
