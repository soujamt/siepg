<?php

namespace App\Policies\Tramite;

use App\Models\Tramite\Tipo;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;

/**
 * Mantenedor de tipos de constancia: solo Administración. No hay borrado: un tipo que ya no se ofrece
 * se desactiva. Los estudiantes ven los tipos disponibles al registrar (Tipo::disponibles).
 */
class TipoPolicy
{
    public function __construct(private readonly SeccionPolicy $secciones)
    {
    }

    public function viewAny(Usuario|UsuarioEstudiante $usuario): bool
    {
        return $this->secciones->administrar($usuario);
    }

    public function create(Usuario|UsuarioEstudiante $usuario): bool
    {
        return $this->secciones->administrar($usuario);
    }

    public function update(Usuario|UsuarioEstudiante $usuario, Tipo $tipo): bool
    {
        return $this->secciones->administrar($usuario);
    }
}
