<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Area;
use App\Models\Tramite\Evaluacion;
use App\Models\Tramite\Expediente;

/**
 * Ruta del trámite, la misma para todas las constancias:
 *
 *   Estudiante pide → Secretaría recibe → Coordinación revisa lo académico → Contabilidad revisa los pagos
 *   → Coordinación hace el informe para Dirección → Secretaría emite la constancia, registra la firma y la entrega.
 *
 * Cada área actúa solo cuando le toca. FlujoExpediente da los pasos; aquí está el orden.
 */
final class Ruta
{
    /** Revisiones en orden: código del área => estado del expediente mientras esa área revisa. */
    public const REVISIONES = [
        Area::COORDINACION => EstadoExpediente::RevisionAcademica,
        Area::CONTABILIDAD => EstadoExpediente::RevisionPagos,
    ];

    /** Área que hace el informe para Dirección, después de las revisiones. */
    public const INFORME = Area::COORDINACION;

    /** Etapas, para mostrar el avance: [nombre, quién, ícono]. */
    public const ETAPAS = [
        ['Solicitud', 'Estudiante', 'file-plus'],
        ['Recepción', 'Secretaría', 'clipboard-check'],
        ['Revisión académica', 'Coordinación', 'file-search'],
        ['Revisión de pagos', 'Contabilidad', 'calculator'],
        ['Informe', 'Coordinación', 'file-detail'],
        ['Constancia y firma', 'Secretaría', 'certification'],
        ['Entrega', 'Secretaría', 'package'],
    ];

    /** Nombre de la revisión que hace el área: "Revisión académica" o "Revisión de pagos". */
    public static function revision(string $codigoArea): string
    {
        return match ($codigoArea) {
            Area::COORDINACION => 'Revisión académica',
            Area::CONTABILIDAD => 'Revisión de pagos',
            default => 'Revisión',
        };
    }

    /** Cómo se lee una revisión terminada: "Aprobada" para Coordinación, "Sin deuda" para Contabilidad. */
    public static function resultado(Evaluacion $evaluacion): string
    {
        return match (true) {
            $evaluacion->estado === EstadoEvaluacion::Conforme && $evaluacion->area?->codigo === Area::CONTABILIDAD => 'Sin deuda',
            $evaluacion->estado === EstadoEvaluacion::Conforme && $evaluacion->area?->codigo === Area::COORDINACION => 'Aprobada',
            default => $evaluacion->estado->etiqueta(),
        };
    }

    /** Estado del expediente mientras revisa el área, o null si el área no revisa. */
    public static function estadoDe(string $codigoArea): ?EstadoExpediente
    {
        return self::REVISIONES[$codigoArea] ?? null;
    }

    /**
     * Estado que le corresponde según sus revisiones: observado si un área lo observó, por recibir si Secretaría
     * aún no lo recibe, la primera revisión de la ruta que falta (o con deuda), el informe y, al final, por emitir.
     * Usa evaluaciones.area.
     */
    public static function estadoSegunRevisiones(Expediente $expediente): EstadoExpediente
    {
        $evaluaciones = $expediente->evaluaciones;

        if ($evaluaciones->contains(fn (Evaluacion $e) => $e->estado === EstadoEvaluacion::Observado)) {
            return EstadoExpediente::Observado;
        }

        if ($expediente->recibido_at === null) {
            return EstadoExpediente::Registrado;
        }

        foreach (self::REVISIONES as $codigo => $estado) {
            $evaluacion = $evaluaciones->first(fn (Evaluacion $e) => $e->area->codigo === $codigo);

            if ($evaluacion?->estado === EstadoEvaluacion::ConDeuda) {
                return EstadoExpediente::ConDeuda;
            }

            if ($evaluacion?->estado === EstadoEvaluacion::Pendiente) {
                return $estado;
            }
        }

        return $expediente->informado_at === null ? EstadoExpediente::EnInforme : EstadoExpediente::PorEmitir;
    }

    /**
     * Etapa en curso (índice de ETAPAS), o la cantidad de etapas si ya terminó.
     * Observado vuelve a la etapa del área que observó; con deuda se queda en la revisión de pagos.
     */
    public static function etapa(Expediente $expediente): int
    {
        return match ($expediente->estado) {
            EstadoExpediente::Registrado => 1,
            EstadoExpediente::Observado => $expediente->recibido_at === null ? 1 : 2,
            EstadoExpediente::RevisionAcademica => 2,
            EstadoExpediente::RevisionPagos, EstadoExpediente::ConDeuda => 3,
            EstadoExpediente::EnInforme => 4,
            EstadoExpediente::PorEmitir, EstadoExpediente::Emitido => 5,
            EstadoExpediente::Listo => 6,
            EstadoExpediente::Entregado => count(self::ETAPAS),
            EstadoExpediente::Anulado => self::etapaAlAnular($expediente),
        };
    }

    /** En un anulado, la etapa en que estaba: la primera sin fecha. */
    private static function etapaAlAnular(Expediente $expediente): int
    {
        $fechas = [
            $expediente->created_at,
            $expediente->recibido_at,
            $expediente->evaluaciones->first(fn (Evaluacion $e) => $e->area->codigo === Area::COORDINACION && $e->estado === EstadoEvaluacion::Conforme)?->evaluado_at,
            $expediente->evaluaciones->first(fn (Evaluacion $e) => $e->area->codigo === Area::CONTABILIDAD && $e->estado === EstadoEvaluacion::Conforme)?->evaluado_at,
            $expediente->informado_at,
            $expediente->firmado_at,
            $expediente->entregado_at,
        ];

        $sinFecha = array_search(null, $fechas, true);

        return $sinFecha === false ? count(self::ETAPAS) : $sinFecha;
    }
}
