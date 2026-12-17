<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\AccionMovimiento;
use App\Enums\Tramite\ClaseInforme;
use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Enums\Tramite\SerieCorrelativo;
use App\Events\Tramite\ConstanciaLista;
use App\Events\Tramite\ExpedienteAnulado;
use App\Events\Tramite\ExpedienteConDeuda;
use App\Events\Tramite\ExpedienteObservado;
use App\Exceptions\Tramite\TramiteException;
use App\Models\Admitido;
use App\Models\Pago;
use App\Models\Tramite\Area;
use App\Models\Tramite\Constancia;
use App\Models\Tramite\Correlativo;
use App\Models\Tramite\Evaluacion;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Movimiento;
use App\Models\Tramite\Requisito;
use App\Models\Tramite\Tipo;
use App\Models\Usuario;
use App\Models\UsuarioEstudiante;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Flujo del expediente. Cada método público es un paso del trámite y se hace completo o no se hace:
 * bloquea la fila del expediente, vuelve a comprobar el estado y el permiso, guarda el cambio y deja
 * el paso en el historial. Si una regla no se cumple lanza TramiteException con un mensaje para el usuario.
 *
 * Sigue la ruta de Ruta, una etapa tras otra:
 *
 *   Estudiante:    registrar → (observado) subsanar → (con deuda) avisarPago
 *   Secretaría:    recibir u observarRecepcion
 *   Coordinación:  aprobar u observar (revisión académica)
 *   Contabilidad:  sinDeuda o conDeuda (revisión de pagos)
 *   Coordinación:  informar (informe para Dirección)
 *   Secretaría:    emitir → firmar → entregar; anular, también Administración
 *
 * Los avisos al estudiante son eventos (ExpedienteObservado, ExpedienteConDeuda, ConstanciaLista, ExpedienteAnulado)
 * que se despachan justo después de confirmar la transacción del paso. Por eso cada paso maneja su propia
 * transacción y no debe llamarse dentro de otra.
 */
class FlujoExpediente
{
    /** Reintentos de la transacción ante un deadlock, por ejemplo dos solicitudes que piden número a la vez. */
    private const INTENTOS = 3;

    /** pago.pago_verificacion: 2 validado por Contabilidad, 1 por validar, 0 observado. */
    private const PAGO_VALIDADO = 2;

    /** Largo de «para qué trámite la necesitas» (tramite_expediente.finalidad). */
    public const LARGO_FINALIDAD = 150;

    /** @var list<Closure> Avisos del paso en curso, que salen si su transacción se confirma. */
    private array $avisos = [];

    public function __construct(private readonly AlmacenDocumentos $almacen, private readonly Informes $informes)
    {
    }

    /* ------------------------------------------------------------------ Estudiante */

    /**
     * Pagos con los que el estudiante puede pedir la constancia: suyos, validados por Contabilidad,
     * del concepto del tipo y que no respaldan otro expediente vigente (el de uno anulado queda libre).
     *
     * @return Collection<int, Pago>
     */
    public function pagosDisponibles(UsuarioEstudiante $estudiante, Tipo $tipo): Collection
    {
        if ($tipo->id_concepto_pago === null) {
            return new Collection();
        }

        return Pago::query()
            ->where('id_persona', $estudiante->id_persona)
            ->where('id_concepto_pago', $tipo->id_concepto_pago)
            ->where('pago_verificacion', self::PAGO_VALIDADO)
            ->whereNotIn('id_pago', Expediente::query()->conPagoVigente()->select('id_pago'))
            ->orderByDesc('pago_fecha')
            ->get();
    }

    /**
     * El estudiante registra su solicitud con un pago validado y el PDF de cada requisito del tipo.
     *
     * @param  array<string, UploadedFile|null>  $archivos  código del requisito => archivo
     * @param  string|null  $finalidad  para qué trámite pide la constancia («reingreso», «retiro de maestría»), si lo dice
     */
    public function registrar(
        UsuarioEstudiante $estudiante,
        Tipo $tipo,
        Admitido $admitido,
        Pago $pago,
        array $archivos,
        ?string $comentario = null,
        ?string $finalidad = null,
    ): Expediente {
        $actor = Actor::estudiante($estudiante);
        $tipo->loadMissing('requisitos', 'conceptoPago');
        $archivos = array_filter($archivos);

        if (! $tipo->activo || $tipo->conceptoPago === null) {
            throw new TramiteException('Esta constancia no está disponible por ahora.');
        }

        if ((int) $admitido->id_persona !== (int) $estudiante->id_persona) {
            throw new TramiteException('El programa elegido no corresponde a tu cuenta.');
        }

        $this->validarPago($pago, $tipo, $estudiante);
        $this->validarArchivos($tipo->requisitos, $archivos, todos: true);
        $comentario = $this->texto($comentario, 500, 'el comentario');
        $finalidad = $this->texto(self::limpiarFinalidad($finalidad), self::LARGO_FINALIDAD, 'para qué trámite la necesitas');

        $anio = (int) now()->year;
        $carpeta = $this->almacen->nuevaCarpeta($anio);

        try {
            // Los archivos se guardan antes de la transacción; si esta falla, se borra la carpeta
            $documentos = $tipo->requisitos
                ->map(fn (Requisito $requisito) => $this->almacen->guardar($carpeta, $requisito, $archivos[$requisito->codigo]))
                ->map(fn (array $documento) => $documento + ['version' => 1, 'vigente' => true]);

            return DB::transaction(function () use ($estudiante, $tipo, $admitido, $pago, $comentario, $finalidad, $anio, $documentos, $actor) {
                $this->exigirPagoLibre($pago);

                $numero = Correlativo::siguiente(SerieCorrelativo::Expediente, $anio);
                $expediente = Expediente::create([
                    'codigo' => SerieCorrelativo::Expediente->formatear($anio, $numero),
                    'anio' => $anio,
                    'correlativo' => $numero,
                    'id_tramite_tipo' => $tipo->id_tramite_tipo,
                    'id_persona' => $estudiante->id_persona,
                    'id_admitido' => $admitido->id_admitido,
                    'id_pago' => $pago->id_pago,
                    'monto' => $tipo->costo,
                    'estado' => EstadoExpediente::Registrado,
                    'comentario' => $comentario,
                    'finalidad' => $finalidad,
                ]);
                $expediente->documentos()->createMany($documentos->all());

                $this->movimiento($expediente, $actor, AccionMovimiento::Registrar, null, EstadoExpediente::Registrado,
                    "Registró la solicitud y adjuntó sus requisitos. El sistema asignó el número {$expediente->codigo}.");

                return $expediente;
            }, self::INTENTOS);
        } catch (Throwable $e) {
            $this->almacen->eliminarCarpeta($carpeta);

            throw $this->traducirPagoRepetido($e);
        }
    }

    /**
     * El estudiante corrige lo observado con nuevas versiones de los documentos o, si le pidieron documentos en
     * físico, con un comentario de que los entregó. Vuelve al área que observó:
     * Secretaría, si lo observó al recibirlo, o Coordinación en la revisión académica.
     *
     * @param  array<string, UploadedFile|null>  $archivos  código del requisito => archivo corregido
     */
    public function subsanar(Expediente $expediente, UsuarioEstudiante $estudiante, array $archivos, ?string $comentario = null): Expediente
    {
        $actor = Actor::estudiante($estudiante);
        $archivos = array_filter($archivos);

        $this->exigirDueno($expediente, $estudiante);
        $this->exigirEstado($expediente, EstadoExpediente::Observado, 'subsanar');
        $requisitos = $expediente->requisitosPedidos();
        $comentario = $this->texto($comentario, 500, 'el comentario');

        // Si le pidieron documentos en físico (CarpetaDeIngreso), responde solo con un comentario
        if ($archivos === [] && $comentario === null) {
            throw new TramiteException('Adjunta el documento corregido o escribe un comentario.');
        }

        $this->validarArchivos($requisitos, $archivos, todos: false);

        $carpeta = $this->carpetaDe($expediente);
        $guardados = [];

        try {
            foreach ($requisitos->whereIn('codigo', array_keys($archivos)) as $requisito) {
                $guardados[] = $this->almacen->guardar($carpeta, $requisito, $archivos[$requisito->codigo]);
            }

            return $this->enTransaccion($expediente, function (Expediente $expediente) use ($guardados, $comentario, $actor) {
                $this->exigirEstado($expediente, EstadoExpediente::Observado, 'subsanar');

                foreach ($guardados as $documento) {
                    $delRequisito = fn () => $expediente->documentos()->where('id_tramite_requisito', $documento['id_tramite_requisito']);
                    $version = (int) $delRequisito()->max('version') + 1;
                    $delRequisito()->update(['vigente' => false]);
                    $expediente->documentos()->create($documento + ['version' => $version, 'vigente' => true]);
                }

                $expediente->evaluaciones()
                    ->where('estado', EstadoEvaluacion::Observado->value)
                    ->update(['estado' => EstadoEvaluacion::Pendiente->value]);

                $nuevo = $this->cambiarEstado($expediente, $this->estadoSegunRevisiones($expediente));
                $descripcion = $guardados
                    ? 'Subsanó la observación: adjuntó '.$this->enumerar(array_column($guardados, 'nombre_original')).'.'
                    : 'Respondió la observación.';

                $this->movimiento($expediente, $actor, AccionMovimiento::Subsanar, EstadoExpediente::Observado, $nuevo,
                    $comentario ? "{$descripcion} Comentario: {$comentario}" : $descripcion);
            });
        } catch (Throwable $e) {
            $this->almacen->eliminar(array_column($guardados, 'ruta'));

            throw $e;
        }
    }

    /**
     * El estudiante con deuda avisa que ya pagó: vuelve a Contabilidad, que revisa otra vez sus pagos.
     * El pago debe estar registrado en SIEPG; Contabilidad lo valida en su módulo, como cualquier pago.
     */
    public function avisarPago(Expediente $expediente, UsuarioEstudiante $estudiante, ?string $comentario = null): Expediente
    {
        $actor = Actor::estudiante($estudiante);
        $this->exigirDueno($expediente, $estudiante);
        $comentario = $this->texto($comentario, 500, 'el comentario');

        return $this->enTransaccion($expediente, function (Expediente $expediente) use ($actor, $comentario) {
            $this->exigirEstado($expediente, EstadoExpediente::ConDeuda, 'avisar el pago de');

            $expediente->evaluaciones()
                ->where('estado', EstadoEvaluacion::ConDeuda->value)
                ->update(['estado' => EstadoEvaluacion::Pendiente->value]);
            $nuevo = $this->cambiarEstado($expediente, $this->estadoSegunRevisiones($expediente));

            $descripcion = 'Avisó que ya pagó su deuda. Contabilidad volverá a revisar sus pagos.';
            $this->movimiento($expediente, $actor, AccionMovimiento::AvisarPago, EstadoExpediente::ConDeuda, $nuevo,
                $comentario ? "{$descripcion} Comentario: {$comentario}" : $descripcion);
        });
    }

    /* ------------------------------------------------------------------ Secretaría */

    /** Secretaría recibe el expediente y el sistema lo envía a la primera revisión de la ruta. */
    public function recibir(Expediente $expediente, Usuario $usuario): Expediente
    {
        $secretaria = $this->exigirArea($usuario, Area::SECRETARIA);
        $actor = Actor::personal($usuario);

        return $this->enTransaccion($expediente, function (Expediente $expediente) use ($secretaria, $usuario, $actor) {
            $this->exigirEstado($expediente, EstadoExpediente::Registrado, 'recibir');

            $areas = $this->areasDeLaRuta();
            foreach ($areas as $area) {
                $expediente->evaluaciones()->firstOrCreate(['id_tramite_area' => $area->id_tramite_area]);
            }

            // Si Secretaría lo observó antes de recibirlo, su revisión queda conforme
            $expediente->evaluaciones()
                ->where('id_tramite_area', $secretaria->id_tramite_area)
                ->update($this->columnasEvaluacion(EstadoEvaluacion::Conforme, $secretaria, $usuario));

            $expediente->recibido_at = now();
            $expediente->recibido_por = $usuario->id_usuario;
            $nuevo = $this->cambiarEstado($expediente, $this->estadoSegunRevisiones($expediente));

            $this->movimiento($expediente, $actor, AccionMovimiento::Recibir, EstadoExpediente::Registrado, $nuevo,
                'Recibió la solicitud y la envió a '.$expediente->enManosDe().' para la '.$this->siguiente($nuevo).'.',
                $secretaria);
        });
    }

    /** Secretaría observa el expediente antes de recibirlo, por ejemplo por un documento ilegible. */
    public function observarRecepcion(Expediente $expediente, Usuario $usuario, string $observacion): Expediente
    {
        $secretaria = $this->exigirArea($usuario, Area::SECRETARIA);
        $actor = Actor::personal($usuario);
        $observacion = $this->texto($observacion, 1000, 'la observación', requerido: true);

        return $this->enTransaccion($expediente, function (Expediente $expediente) use ($secretaria, $usuario, $actor, $observacion) {
            $this->exigirEstado($expediente, EstadoExpediente::Registrado, 'observar');

            $this->registrarObservacion($expediente, $secretaria, $usuario, $observacion);
            $nuevo = $this->cambiarEstado($expediente, EstadoExpediente::Observado);

            $this->movimiento($expediente, $actor, AccionMovimiento::Observar, EstadoExpediente::Registrado, $nuevo,
                "{$secretaria->nombre} observó al recibir: {$observacion}", $secretaria);
            $this->alConfirmar(fn () => ExpedienteObservado::dispatch($expediente, $secretaria, $observacion));
        });
    }

    /**
     * Secretaría genera la constancia: la sigla del tipo y el siguiente número del año, que comparten todas
     * (CNA816), y lo que tomó del récord académico si el texto del tipo lo lleva (PlantillaConstancia::A_MANO).
     * El PDF se arma al imprimirla (ConstanciaPdf), así que ruta_pdf queda vacía.
     *
     * @param  array<string, mixed>  $aMano  la fecha de matrícula, la de egreso o el ciclo, según el texto
     */
    public function emitir(Expediente $expediente, Usuario $usuario, array $aMano = []): Expediente
    {
        $secretaria = $this->exigirArea($usuario, Area::SECRETARIA);
        $actor = Actor::personal($usuario);

        return $this->enTransaccion($expediente, function (Expediente $expediente) use ($secretaria, $usuario, $actor, $aMano) {
            $this->exigirEstado($expediente, EstadoExpediente::PorEmitir, 'emitir la constancia de');
            $tipo = $expediente->tipo;
            $datos = PlantillaConstancia::revisarAMano($tipo->textoConstancia(), $aMano);

            // Salta los números que ya tiene otra constancia (si Administración fijó uno menor)
            $anio = (int) now()->year;
            do {
                $numero = Correlativo::siguiente(SerieCorrelativo::Constancia, $anio);
            } while (Constancia::correlativoUsado($anio, $numero));

            $constancia = $expediente->constancia()->create([
                'anio' => $anio,
                'correlativo' => $numero,
                'numero' => SerieCorrelativo::Constancia->formatear($anio, $numero, $tipo->siglaDelNumero()),
                'datos' => $datos !== [] ? $datos : null,
                'emitido_por' => $usuario->id_usuario,
            ]);

            $expediente->emitido_at = now();
            $nuevo = $this->cambiarEstado($expediente, EstadoExpediente::Emitido);

            $this->movimiento($expediente, $actor, AccionMovimiento::Emitir, EstadoExpediente::PorEmitir, $nuevo,
                "Generó la constancia N° {$constancia->numero}.", $secretaria);
        });
    }

    /** Secretaría registra que el director firmó la constancia; el estudiante ya puede recogerla. */
    public function firmar(Expediente $expediente, Usuario $usuario): Expediente
    {
        $secretaria = $this->exigirArea($usuario, Area::SECRETARIA);
        $actor = Actor::personal($usuario);

        return $this->enTransaccion($expediente, function (Expediente $expediente) use ($secretaria, $usuario, $actor) {
            $this->exigirEstado($expediente, EstadoExpediente::Emitido, 'registrar la firma de');

            $expediente->firmado_at = now();
            $expediente->firmado_por = $usuario->id_usuario;
            $nuevo = $this->cambiarEstado($expediente, EstadoExpediente::Listo);

            $this->movimiento($expediente, $actor, AccionMovimiento::Firmar, EstadoExpediente::Emitido, $nuevo,
                'Registró la firma del director. La constancia está lista para recoger.', $secretaria);
            $this->alConfirmar(fn () => ConstanciaLista::dispatch($expediente));
        });
    }

    /** Secretaría entrega la constancia al estudiante o a quien él autorizó. */
    public function entregar(Expediente $expediente, Usuario $usuario, string $entregadoA): Expediente
    {
        $secretaria = $this->exigirArea($usuario, Area::SECRETARIA);
        $actor = Actor::personal($usuario);
        $entregadoA = $this->texto($entregadoA, 150, 'a quién se entregó', requerido: true);

        return $this->enTransaccion($expediente, function (Expediente $expediente) use ($secretaria, $usuario, $actor, $entregadoA) {
            $this->exigirEstado($expediente, EstadoExpediente::Listo, 'entregar');

            $expediente->entregado_at = now();
            $expediente->entregado_por = $usuario->id_usuario;
            $expediente->entregado_a = $entregadoA;
            $nuevo = $this->cambiarEstado($expediente, EstadoExpediente::Entregado);

            $this->movimiento($expediente, $actor, AccionMovimiento::Entregar, EstadoExpediente::Listo, $nuevo,
                "Entregó la constancia a {$entregadoA}. Expediente finalizado.", $secretaria);
        });
    }

    /**
     * Secretaría o un administrador anula un expediente abierto, con motivo. Su pago queda libre para otra
     * solicitud del estudiante; el expediente lo conserva en id_pago para el historial.
     */
    public function anular(Expediente $expediente, Usuario $usuario, string $motivo): Expediente
    {
        $area = $this->exigirAlgunaArea($usuario, [Area::SECRETARIA, Area::ADMINISTRACION]);
        $actor = Actor::personal($usuario);
        $motivo = $this->texto($motivo, 500, 'el motivo', requerido: true);

        return $this->enTransaccion($expediente, function (Expediente $expediente) use ($area, $usuario, $actor, $motivo) {
            $this->exigirEstado($expediente, EstadoExpediente::abiertos(), 'anular');

            $anterior = $expediente->estado;
            $expediente->anulado_at = now();
            $expediente->anulado_por = $usuario->id_usuario;
            $expediente->motivo_anulacion = $motivo;
            $nuevo = $this->cambiarEstado($expediente, EstadoExpediente::Anulado);

            $this->movimiento($expediente, $actor, AccionMovimiento::Anular, $anterior, $nuevo, "Anuló el expediente. Motivo: {$motivo}", $area);
            $this->alConfirmar(fn () => ExpedienteAnulado::dispatch($expediente, $motivo));
        });
    }

    /* ------------------------------------------------------------------ Coordinación y Contabilidad */

    /** Coordinación aprueba la revisión académica: pasa a Contabilidad para la revisión de pagos. */
    public function aprobar(Expediente $expediente, Usuario $usuario): Expediente
    {
        $area = $this->exigirArea($usuario, Area::COORDINACION);
        $actor = Actor::personal($usuario);

        return $this->enTransaccion($expediente, function (Expediente $expediente) use ($area, $usuario, $actor) {
            $revision = $this->revisionEnTurno($expediente, $area, EstadoExpediente::RevisionAcademica, 'aprobar');

            $revision->update($this->columnasEvaluacion(EstadoEvaluacion::Conforme, $area, $usuario));
            $nuevo = $this->cambiarEstado($expediente, $this->estadoSegunRevisiones($expediente));

            $this->movimiento($expediente, $actor, AccionMovimiento::Aprobar, EstadoExpediente::RevisionAcademica, $nuevo,
                'Aprobó la revisión académica. Pasó a '.$expediente->enManosDe().' para la '.$this->siguiente($nuevo).'.', $area);
        });
    }

    /**
     * Coordinación observa en la revisión académica: el estudiante corrige y vuelve a Coordinación. Puede pedirle
     * documentos de su carpeta de ingreso (CarpetaDeIngreso), que trae en físico; entonces el texto es opcional.
     *
     * @param  list<string>  $documentosDeIngreso  códigos de CarpetaDeIngreso::DOCUMENTOS
     */
    public function observar(Expediente $expediente, Usuario $usuario, string $observacion, array $documentosDeIngreso = []): Expediente
    {
        $area = $this->exigirArea($usuario, Area::COORDINACION);
        $actor = Actor::personal($usuario);
        $texto = $this->texto($observacion, 1000, 'la observación', requerido: $documentosDeIngreso === []);
        $programa = $expediente->admitido?->programa_proceso?->programa_plan?->programa;
        $observacion = CarpetaDeIngreso::observacion($texto, array_values(array_unique($documentosDeIngreso)), $programa);
        $faltan = CarpetaDeIngreso::resumen($documentosDeIngreso, $programa);
        $historial = 'Observó en la revisión académica'.($texto !== null ? ": {$texto}" : '.')
            .($faltan !== '' ? (preg_match('/[.!?]$/u', $texto ?? '.') ? '' : '.')." Pidió traer en físico: {$faltan}." : '');

        return $this->enTransaccion($expediente, function (Expediente $expediente) use ($area, $usuario, $actor, $observacion, $historial) {
            $this->revisionEnTurno($expediente, $area, EstadoExpediente::RevisionAcademica, 'observar');

            $this->registrarObservacion($expediente, $area, $usuario, $observacion);
            $nuevo = $this->cambiarEstado($expediente, EstadoExpediente::Observado);

            $this->movimiento($expediente, $actor, AccionMovimiento::Observar, EstadoExpediente::RevisionAcademica, $nuevo, $historial, $area);
            $this->alConfirmar(fn () => ExpedienteObservado::dispatch($expediente, $area, $observacion));
        });
    }

    /**
     * Contabilidad revisó los pagos y el estudiante no tiene deuda: pasa a Coordinación para el informe.
     * También sirve cuando tenía deuda y Contabilidad ya validó su pago.
     */
    /**
     * Contabilidad verificó que no tiene deuda (o que ya la pagó): genera el informe de no adeudo y pasa a
     * Coordinación para el informe para Dirección.
     *
     * @param  array<string, mixed>  $informe  número, fecha y texto del informe (Informes::borrador); vacío, lo que propone el sistema
     */
    public function sinDeuda(Expediente $expediente, Usuario $usuario, array $informe = []): Expediente
    {
        $area = $this->exigirArea($usuario, Area::CONTABILIDAD);
        $actor = Actor::personal($usuario);

        return $this->enTransaccion($expediente, function (Expediente $expediente) use ($area, $usuario, $actor, $informe) {
            $anterior = $expediente->estado;
            $revision = $this->revisionEnTurno($expediente, $area, [EstadoExpediente::RevisionPagos, EstadoExpediente::ConDeuda], 'revisar los pagos de');

            $revision->update($this->columnasEvaluacion(EstadoEvaluacion::Conforme, $area, $usuario) + ['monto_deuda' => null]);
            $generado = $this->informes->crear($expediente, ClaseInforme::NoAdeudo, $usuario, $informe, $revision);
            $nuevo = $this->cambiarEstado($expediente, $this->estadoSegunRevisiones($expediente));

            $this->movimiento($expediente, $actor, AccionMovimiento::SinDeuda, $anterior, $nuevo,
                ($anterior === EstadoExpediente::ConDeuda ? 'Verificó que el estudiante regularizó su deuda.' : 'Verificó los pagos: no tiene deuda.')
                ." Generó el Informe de no adeudo Nº {$generado->numero} y pasó a ".$expediente->enManosDe().' para el informe.', $area);
            $this->alConfirmar(fn () => rescue(fn () => $this->informes->guardarPdf($generado))); // si falla, se arma al abrirlo
        });
    }

    /**
     * Contabilidad encontró un saldo pendiente: el expediente espera a que el estudiante pague y avise.
     * El cuadro tiene los pagos por ciclo; el saldo es la suma de sus saldos y el detalle, los ciclos que deben:
     * el estudiante los ve en su trámite y por correo.
     */
    public function conDeuda(Expediente $expediente, Usuario $usuario, CuadroDeuda $cuadro, array $informe = []): Expediente
    {
        $area = $this->exigirArea($usuario, Area::CONTABILIDAD);
        $actor = Actor::personal($usuario);
        $monto = $cuadro->total();
        $detalle = $cuadro->resumen();

        return $this->enTransaccion($expediente, function (Expediente $expediente) use ($area, $usuario, $actor, $monto, $detalle, $informe, $cuadro) {
            $revision = $this->revisionEnTurno($expediente, $area, EstadoExpediente::RevisionPagos, 'registrar la deuda de');

            $revision->fill($this->columnasEvaluacion(EstadoEvaluacion::ConDeuda, $area, $usuario) + ['observacion' => $detalle, 'monto_deuda' => $monto]);
            $revision->veces_observado = (int) $revision->veces_observado + 1;
            $revision->save();
            $generado = $this->informes->crear($expediente, ClaseInforme::Deuda, $usuario, $informe, $revision, $cuadro);
            $nuevo = $this->cambiarEstado($expediente, EstadoExpediente::ConDeuda);

            $this->movimiento($expediente, $actor, AccionMovimiento::ConDeuda, EstadoExpediente::RevisionPagos, $nuevo,
                sprintf('Verificó los pagos: tiene un saldo pendiente de S/ %s. %s Generó el Informe de deuda Nº %s.', number_format($monto, 2), $detalle, $generado->numero), $area);
            $this->alConfirmar(fn () => rescue(fn () => $this->informes->guardarPdf($generado))); // si falla, se arma al abrirlo
            $this->alConfirmar(fn () => ExpedienteConDeuda::dispatch($expediente, $monto, $detalle));
        });
    }

    /**
     * Coordinación genera el informe para Dirección: pasa a Secretaría para emitir la constancia.
     *
     * @param  array<string, mixed>  $informe  número, fecha, recomendación y la confirmación de que no tiene
     *                                         documentos pendientes (Informes::borrador)
     */
    public function informar(Expediente $expediente, Usuario $usuario, array $informe = ['confirmado' => true]): Expediente
    {
        $area = $this->exigirArea($usuario, Ruta::INFORME);
        $actor = Actor::personal($usuario);

        return $this->enTransaccion($expediente, function (Expediente $expediente) use ($area, $usuario, $actor, $informe) {
            $this->exigirEstado($expediente, EstadoExpediente::EnInforme, 'hacer el informe de');

            $generado = $this->informes->crear($expediente, ClaseInforme::Direccion, $usuario, $informe);
            $expediente->informado_at = now();
            $expediente->informado_por = $usuario->id_usuario;
            $nuevo = $this->cambiarEstado($expediente, $this->estadoSegunRevisiones($expediente));

            $this->movimiento($expediente, $actor, AccionMovimiento::Informar, EstadoExpediente::EnInforme, $nuevo,
                "Generó el Informe para Dirección Nº {$generado->numero} y lo envió a Secretaría para emitir la constancia.", $area);
            $this->alConfirmar(fn () => rescue(fn () => $this->informes->guardarPdf($generado))); // si falla, se arma al abrirlo
        });
    }

    /* ------------------------------------------------------------------ Reglas */

    private function validarPago(Pago $pago, Tipo $tipo, UsuarioEstudiante $estudiante): void
    {
        if ((int) $pago->id_persona !== (int) $estudiante->id_persona || $pago->trashed()) {
            throw new TramiteException('El pago elegido no está registrado a tu nombre.');
        }

        if ((int) $pago->pago_verificacion !== self::PAGO_VALIDADO) {
            throw new TramiteException('Contabilidad aún no valida ese pago. Podrás usarlo cuando lo valide.');
        }

        if ((int) $pago->id_concepto_pago !== (int) $tipo->id_concepto_pago) {
            throw new TramiteException("Ese pago no corresponde a esta constancia: debe ser por «{$tipo->conceptoPago->concepto_pago}».");
        }

        if ((float) $pago->pago_monto < (float) $tipo->costo) {
            throw new TramiteException(sprintf('El monto pagado (S/ %.2f) es menor al costo de la constancia (S/ %.2f).', $pago->pago_monto, $tipo->costo));
        }

        $this->exigirPagoLibre($pago);
    }

    private function exigirPagoLibre(Pago $pago): void
    {
        $codigo = Expediente::query()->conPagoVigente()->where('id_pago', $pago->id_pago)->value('codigo');

        if ($codigo !== null) {
            throw new TramiteException("Ese pago ya se usó en el expediente {$codigo}.");
        }
    }

    /** Si dos solicitudes usan el mismo pago a la vez, el índice único de id_pago_vigente frena a la segunda. */
    private function traducirPagoRepetido(Throwable $e): Throwable
    {
        $esPagoRepetido = $e instanceof QueryException
            && ($e->errorInfo[1] ?? null) === 1062
            && str_contains($e->getMessage(), 'id_pago_vigente_unique');

        return $esPagoRepetido ? new TramiteException('Ese pago ya se usó en otra solicitud.', 0, $e) : $e;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Requisito>  $requisitos
     * @param  array<string, mixed>  $archivos
     */
    private function validarArchivos($requisitos, array $archivos, bool $todos): void
    {
        if (array_diff(array_keys($archivos), $requisitos->pluck('codigo')->all()) !== []) {
            throw new TramiteException('Hay archivos que no corresponden a esta constancia.');
        }

        if ($todos) {
            $faltan = $requisitos->reject(fn (Requisito $requisito) => isset($archivos[$requisito->codigo]));

            if ($faltan->isNotEmpty()) {
                throw new TramiteException('Falta adjuntar: '.$this->enumerar($faltan->pluck('nombre')->all()).'.');
            }
        }

        foreach ($requisitos as $requisito) {
            if (isset($archivos[$requisito->codigo])) {
                $this->almacen->validar($requisito, $archivos[$requisito->codigo]);
            }
        }
    }

    private function exigirArea(Usuario $usuario, string $codigo): Area
    {
        return $this->exigirAlgunaArea($usuario, [$codigo]);
    }

    /** @param  list<string>  $codigos */
    private function exigirAlgunaArea(Usuario $usuario, array $codigos): Area
    {
        $area = Area::query()->delUsuario($usuario)->whereIn('codigo', $codigos)->first();

        if ($area === null) {
            $nombres = Area::query()->whereIn('codigo', $codigos)->get()
                ->sortBy(fn (Area $area) => array_search($area->codigo, $codigos, true))
                ->pluck('nombre')->all();

            throw new TramiteException('Esta acción le corresponde a '.$this->enumerar($nombres, 'o').'.');
        }

        return $area;
    }

    private function exigirDueno(Expediente $expediente, UsuarioEstudiante $estudiante): void
    {
        if ((int) $expediente->id_persona !== (int) $estudiante->id_persona) {
            throw new TramiteException('Este expediente no es tuyo.');
        }
    }

    /** @param  EstadoExpediente|list<EstadoExpediente>  $permitidos */
    private function exigirEstado(Expediente $expediente, EstadoExpediente|array $permitidos, string $accion): void
    {
        $permitidos = is_array($permitidos) ? $permitidos : [$permitidos];

        if (! in_array($expediente->estado, $permitidos, true)) {
            throw new TramiteException(sprintf('No se puede %s el expediente %s porque está %s.',
                $accion, $expediente->codigo, mb_strtolower($expediente->estado->etiqueta())));
        }
    }

    /**
     * Revisión del área cuando le toca: el expediente está en su etapa y su revisión, derivada al recibirlo.
     *
     * @param  EstadoExpediente|list<EstadoExpediente>  $estados
     */
    private function revisionEnTurno(Expediente $expediente, Area $area, EstadoExpediente|array $estados, string $accion): Evaluacion
    {
        $this->exigirEstado($expediente, $estados, $accion);

        $revision = $expediente->evaluaciones()->where('id_tramite_area', $area->id_tramite_area)->first();

        if ($revision === null) {
            throw new TramiteException("El expediente {$expediente->codigo} no está derivado a {$area->nombre}.");
        }

        return $revision;
    }

    /* ------------------------------------------------------------------ Apoyo */

    /**
     * Ejecuta el paso con la fila del expediente bloqueada, despacha sus avisos cuando la transacción
     * se confirma y devuelve el expediente actualizado.
     */
    private function enTransaccion(Expediente $expediente, Closure $paso): Expediente
    {
        DB::transaction(function () use ($expediente, $paso) {
            $this->avisos = []; // un reintento empieza de cero
            $bloqueado = Expediente::query()->whereKey($expediente->getKey())->lockForUpdate()->firstOrFail();
            $paso($bloqueado);
        }, self::INTENTOS);

        [$avisos, $this->avisos] = [$this->avisos, []];
        foreach ($avisos as $aviso) {
            $aviso();
        }

        return $expediente->refresh();
    }

    private function estadoSegunRevisiones(Expediente $expediente): EstadoExpediente
    {
        return Ruta::estadoSegunRevisiones($expediente->load('evaluaciones.area'));
    }

    /** Áreas activas que revisan, en el orden de la ruta. */
    private function areasDeLaRuta(): Collection
    {
        $orden = array_keys(Ruta::REVISIONES);

        return Area::query()->whereIn('codigo', $orden)->activas()->get()
            ->sortBy(fn (Area $area) => array_search($area->codigo, $orden, true))
            ->values();
    }

    /** "revisión académica", "revisión de pagos" o "el informe", según el estado al que pasa. */
    private function siguiente(EstadoExpediente $estado): string
    {
        return match ($estado) {
            EstadoExpediente::RevisionAcademica => 'revisión académica',
            EstadoExpediente::RevisionPagos => 'revisión de pagos',
            EstadoExpediente::EnInforme => 'elaboración del informe',
            default => 'emisión de la constancia',
        };
    }

    private function cambiarEstado(Expediente $expediente, EstadoExpediente $nuevo): EstadoExpediente
    {
        $expediente->estado = $nuevo;

        if ($nuevo === EstadoExpediente::PorEmitir && $expediente->conforme_at === null) {
            $expediente->conforme_at = now();
        }

        $expediente->save();

        return $nuevo;
    }

    private function registrarObservacion(Expediente $expediente, Area $area, Usuario $usuario, string $observacion): void
    {
        $evaluacion = $expediente->evaluaciones()->firstOrNew(['id_tramite_area' => $area->id_tramite_area]);
        $evaluacion->fill($this->columnasEvaluacion(EstadoEvaluacion::Observado, $area, $usuario) + ['observacion' => $observacion]);
        $evaluacion->veces_observado = (int) $evaluacion->veces_observado + 1;
        $evaluacion->save();
    }

    private function columnasEvaluacion(EstadoEvaluacion $estado, Area $area, Usuario $usuario): array
    {
        return [
            'estado' => $estado->value,
            'id_usuario' => $usuario->id_usuario,
            'cargo' => mb_substr($area->cargoDe($usuario), 0, 150),
            'evaluado_at' => now(),
        ];
    }

    private function movimiento(
        Expediente $expediente,
        Actor $actor,
        AccionMovimiento $accion,
        ?EstadoExpediente $anterior,
        ?EstadoExpediente $nuevo,
        string $descripcion,
        ?Area $area = null,
    ): Movimiento {
        return Movimiento::create([
            'id_tramite_expediente' => $expediente->id_tramite_expediente,
            'accion' => $accion,
            'estado_anterior' => $anterior,
            'estado_nuevo' => $nuevo,
            'id_tramite_area' => $area?->id_tramite_area,
            'descripcion' => $descripcion,
        ] + $actor->columnasMovimiento());
    }

    /** Guarda un aviso para despacharlo cuando se confirme la transacción del paso (ver enTransaccion). */
    private function alConfirmar(Closure $aviso): void
    {
        $this->avisos[] = $aviso;
    }

    private function carpetaDe(Expediente $expediente): string
    {
        $ruta = $expediente->documentos()->value('ruta');

        return $ruta !== null ? dirname($ruta) : $this->almacen->nuevaCarpeta($expediente->anio);
    }

    /** Recorta el texto, lo deja en null si está vacío y valida que sea obligatorio o que no pase del máximo. */
    /**
     * «Para el trámite de reingreso.» → «reingreso»: lo que sigue a «para continuar con su trámite de» en el informe.
     * Quita lo que el estudiante escriba de más al inicio y el punto final, y junta los espacios.
     */
    public static function limpiarFinalidad(?string $finalidad): string
    {
        $finalidad = trim(preg_replace('/\s+/u', ' ', (string) $finalidad));
        $finalidad = preg_replace('/^(para\s+)?((continuar|seguir)\s+(con\s+)?)?((el|mi|su)\s+)?(tr[aá]mite\s+(de\s+)?)?/iu', '', $finalidad);

        return mb_strtoupper(mb_substr($finalidad, 0, 1)).rtrim(mb_substr($finalidad, 1), ' .;,');
    }

    private function texto(?string $valor, int $maximo, string $campo, bool $requerido = false): ?string
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            if ($requerido) {
                throw new TramiteException('Escribe '.$campo.'.');
            }

            return null;
        }

        if (mb_strlen($valor) > $maximo) {
            throw new TramiteException(sprintf('%s no puede pasar de %d caracteres.', mb_strtoupper(mb_substr($campo, 0, 1)).mb_substr($campo, 1), $maximo));
        }

        return $valor;
    }

    /** ["A"] → "A"; ["A", "B"] → "A y B"; ["A", "B", "C"] → "A, B y C". */
    private function enumerar(array $elementos, string $conjuncion = 'y'): string
    {
        $elementos = array_values($elementos);
        $ultimo = array_pop($elementos);

        return $elementos === [] ? (string) $ultimo : implode(', ', $elementos)." {$conjuncion} {$ultimo}";
    }
}
