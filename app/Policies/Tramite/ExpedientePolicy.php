<?php

namespace App\Policies\Tramite;

use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Area;
use App\Models\Tramite\Evaluacion;
use App\Models\Tramite\Expediente;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\AreasDelUsuario;
use App\Services\Tramite\CuentaNueva;
use App\Services\Tramite\Ruta;
use Illuminate\Auth\Access\Response;

/**
 * Quién ve un expediente y qué paso puede dar sobre él.
 *
 * Ver: el estudiante, los suyos; Secretaría y Administración, todos; Coordinación y Contabilidad,
 * los que Secretaría ya recibió y derivó a su área (también después de revisarlos). Los listados aplican la misma regla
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

    /** Corregir lo que escribió al crear su cuenta o al agregar un programa: antes de recibir la primera solicitud, que lo da por bueno. */
    public function corregirDatos(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        return $this->recibir($usuario, $expediente) && CuentaNueva::de($expediente) !== null;
    }

    /** Cerrar una cuenta que nadie ha comprobado, porque el récord es de otra persona. También mientras espera que corrija su solicitud. */
    public function cerrarCuenta(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        return $this->deArea($usuario, Area::SECRETARIA)
            && in_array($expediente->estado, [EstadoExpediente::Registrado, EstadoExpediente::Observado], true)
            && CuentaNueva::de($expediente)?->esNueva() === true;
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

    /** Pedirle algo al estudiante: Coordinación, en la revisión académica y también al hacer el informe, si entonces ve que falta algo. */
    public function observar(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        return $this->revisar($usuario, $expediente) || $this->informar($usuario, $expediente);
    }

    /** Revisión académica: Coordinación la aprueba cuando el expediente está en su etapa. */
    public function revisar(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        return $this->deArea($usuario, Area::COORDINACION) && $expediente->estado === EstadoExpediente::RevisionAcademica;
    }

    /** Revisión de pagos: Contabilidad marca sin deuda o con deuda; con deuda, puede darla por pagada. */
    public function revisarPagos(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        return $this->deArea($usuario, Area::CONTABILIDAD)
            && in_array($expediente->estado, [EstadoExpediente::RevisionPagos, EstadoExpediente::ConDeuda], true);
    }

    /** Informe para Dirección, después de las revisiones. */
    public function informar(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        return $this->deArea($usuario, Ruta::INFORME) && $expediente->estado === EstadoExpediente::EnInforme;
    }

    /** El estudiante con deuda avisa que ya pagó. */
    public function avisarPago(Usuario|UsuarioEstudiante $usuario, Expediente $expediente): bool
    {
        return $usuario instanceof UsuarioEstudiante
            && $this->esDelEstudiante($usuario, $expediente)
            && $expediente->estado === EstadoExpediente::ConDeuda;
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
        return $this->deArea($usuario, Area::SECRETARIA) && $expediente->estado === $estado;
    }

    private function deArea(Usuario|UsuarioEstudiante $usuario, string $codigo): bool
    {
        return $usuario instanceof Usuario && $this->areas->perteneceA($usuario, $codigo);
    }
}
