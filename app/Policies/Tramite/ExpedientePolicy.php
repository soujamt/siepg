<?php

namespace App\Policies\Tramite;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Area;
use App\Models\Tramite\Evaluacion;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\AreasDelUsuario;
use Illuminate\Auth\Access\Response;

/**
 * Quién ve un expediente y qué paso puede dar sobre él.
 *
 * Ver: el estudiante, los suyos; Secretaría y Administración, todos; Coordinación y Contabilidad,
 * los que se derivaron a su área (también después de evaluarlos). Los listados aplican la misma regla
 * con Expediente::visiblesPara.
 *
 * Los pasos incluyen el estado, para mostrar solo los botones que sirven en ese momento.
 * FlujoExpediente vuelve a comprobar todo al ejecutar el paso y explica por qué no se puede.
 */
class ExpedientePolicy
{
    public function __construct(private readonly AreasDelUsuario $areas)
    {
    }

    /** Entrar a un listado de expedientes; cada uno ve solo los que le tocan. */
    public function viewAny(Usuario|UsuarioEstudiante $usuario): bool
    {
        return $usuario instanceof UsuarioEstudiante || $this->areas->de($usuario)->isNotEmpty();
    }

    /** A quien no puede verlo se le responde 404, para no confirmar que existe. */
    public function view(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): Response
    {
        return $this->puedeVer($usuario, $expediente) ? Response::allow() : Response::denyAsNotFound();
    }

    /** Registrar una solicitud: solo estudiantes. */
    public function create(Usuario|UsuarioEstudiante $usuario): bool
    {
        return $usuario instanceof UsuarioEstudiante;
    }

    public function subsanar(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        return $usuario instanceof UsuarioEstudiante
            && $this->esDelEstudiante($usuario, $expediente)
            && $expediente->estado === EstadoExpediente::Observado;
    }

    /** Recibir el expediente, u observarlo antes de recibirlo. */
    public function recibir(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        return $this->deSecretaria($usuario, $expediente, EstadoExpediente::Registrado);
    }

    public function emitir(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        return $this->deSecretaria($usuario, $expediente, EstadoExpediente::PorEmitir);
    }

    public function firmar(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        return $this->deSecretaria($usuario, $expediente, EstadoExpediente::Emitido);
    }

    public function entregar(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        return $this->deSecretaria($usuario, $expediente, EstadoExpediente::Listo);
    }

    public function anular(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        return $usuario instanceof Usuario
            && $this->areas->perteneceA($usuario, Area::SECRETARIA, Area::ADMINISTRACION)
            && ! $expediente->estado->esFinal();
    }

    /**
     * Dar conformidad u observar: el usuario pertenece a un área que aún debe evaluarlo.
     * Con $area, pregunta por esa área en particular.
     */
    public function evaluar(Usuario|UsuarioEstudiante $usuario, Expediente $expediente, ?Area $area = null): bool
    {
        if (! $usuario instanceof Usuario
            || ! in_array($expediente->estado, [EstadoExpediente::EnEvaluacion, EstadoExpediente::Observado], true)) {
            return false;
        }

        $evaluadoras = $this->areas->evaluadoras($usuario);

        return $expediente->evaluaciones->contains(fn (Evaluacion $evaluacion) => $evaluacion->estado === EstadoEvaluacion::Pendiente
            && in_array((int) $evaluacion->id_tramite_area, $evaluadoras, true)
            && ($area === null || (int) $evaluacion->id_tramite_area === (int) $area->getKey()));
    }

    private function puedeVer(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        if ($usuario instanceof UsuarioEstudiante) {
            return $this->esDelEstudiante($usuario, $expediente);
        }

        if ($this->areas->perteneceA($usuario, Area::SECRETARIA, Area::ADMINISTRACION)) {
            return true;
        }

        $evaluadoras = $this->areas->evaluadoras($usuario);

        return $expediente->evaluaciones->contains(fn (Evaluacion $evaluacion) => in_array((int) $evaluacion->id_tramite_area, $evaluadoras, true));
    }

    private function esDelEstudiante(UsuarioEstudiante $estudiante, Expediente $expediente): bool
    {
        return (int) $expediente->id_persona === (int) $estudiante->id_persona;
    }

    private function deSecretaria(Usuario|UsuarioEstudiante $usuario, Expediente $expediente, EstadoExpediente $estado): bool
    {
        return $usuario instanceof Usuario
            && $this->areas->perteneceA($usuario, Area::SECRETARIA)
            && $expediente->estado === $estado;
    }
}
