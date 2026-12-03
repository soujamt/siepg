<?php

namespace App\Policies\Tramite;

use App\Models\Tramite\Area;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\AreasDelUsuario;

/**
 * Secciones del módulo para el personal, registradas como gates en TramiteServiceProvider:
 *
 *   tramite.personal     entrar al módulo: pertenece a alguna área activa
 *   tramite.recepcion    bandeja de Secretaría: recibir, emitir, firmar y entregar
 *   tramite.evaluacion   bandeja de las áreas que evalúan (Coordinación, Contabilidad)
 *   tramite.reportes     constancias emitidas y reportes: Secretaría y Administración
 *   tramite.administrar  tipos de constancia y usuarios de cada área: Administración
 *
 * En Blade: @can('tramite.recepcion') … @endcan
 */
class SeccionPolicy
{
    public function __construct(private readonly AreasDelUsuario $areas)
    {
    }

    public function personal(Usuario|UsuarioEstudiante $usuario): bool
    {
        return $usuario instanceof Usuario && $this->areas->de($usuario)->isNotEmpty();
    }

    public function recepcion(Usuario|UsuarioEstudiante $usuario): bool
    {
        return $this->perteneceA($usuario, Area::SECRETARIA);
    }

    public function evaluacion(Usuario|UsuarioEstudiante $usuario): bool
    {
        return $usuario instanceof Usuario && $this->areas->evaluadoras($usuario) !== [];
    }

    public function reportes(Usuario|UsuarioEstudiante $usuario): bool
    {
        return $this->perteneceA($usuario, Area::SECRETARIA, Area::ADMINISTRACION);
    }

    public function administrar(Usuario|UsuarioEstudiante $usuario): bool
    {
        return $this->perteneceA($usuario, Area::ADMINISTRACION);
    }

    private function perteneceA(Usuario|UsuarioEstudiante $usuario, string ...$codigos): bool
    {
        return $usuario instanceof Usuario && $this->areas->perteneceA($usuario, ...$codigos);
    }
}
