<?php

namespace App\Policies\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Area;
use App\Models\Tramite\Constancia;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\AreasDelUsuario;

class ConstanciaPolicy
{
    public function __construct(private readonly AreasDelUsuario $areas)
    {
    }

    /**
     * Imprimir el PDF para la firma del director, o volver a imprimirlo: Secretaría y Administración, mientras el
     * expediente no esté anulado. El estudiante recibe la constancia firmada en papel.
     */
    public function imprimir(Usuario|UsuarioEstudiante $usuario, Constancia $constancia): bool
    {
        return $usuario instanceof Usuario
            && $this->areas->perteneceA($usuario, Area::SECRETARIA, Area::ADMINISTRACION)
            && $constancia->expediente->estado !== EstadoExpediente::Anulado;
    }
}
