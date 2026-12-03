<?php

namespace App\Policies\Tramite;

use App\Models\Tramite\Documento;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use Illuminate\Auth\Access\Response;

/** Un PDF adjunto lo ve quien puede ver su expediente, incluidas sus versiones anteriores. */
class DocumentoPolicy
{
    public function __construct(private readonly ExpedientePolicy $expedientes)
    {
    }

    public function view(Usuario|UsuarioEstudiante $usuario, Documento $documento): Response
    {
        return $this->expedientes->view($usuario, $documento->expediente);
    }
}
