<?php

namespace App\Policies\Tramite;

use App\Models\Tramite\Informe;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class InformePolicy
{
    /**
     * Ver el PDF de un informe: el personal que puede ver el expediente. Son documentos internos: el estudiante
     * no los ve.
     */
    public function view(Usuario|UsuarioEstudiante $usuario, Informe $informe): Response
    {
        return $usuario instanceof Usuario && Gate::forUser($usuario)->allows('view', $informe->expediente)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
