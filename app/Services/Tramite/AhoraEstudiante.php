<?php

namespace App\Services\Tramite;

use App\Enums\Tramite\AccionMovimiento;
use App\Enums\Tramite\EstadoEvaluacion;
use App\Enums\Tramite\EstadoExpediente;
use App\Models\Tramite\Evaluacion;
use App\Models\Tramite\Expediente;

/**
 * Lo que el estudiante lee sobre su expediente en cada estado: qué pasa ahora, quién lo tiene y si debe hacer algo.
 * Lo usan el recuadro "Ahora" del detalle (etiqueta, título y texto) y las tarjetas de Mis trámites (la línea corta).
 * En el detalle conviene tener cargados evaluaciones.area y movimientos.
 */
final class AhoraEstudiante
{
    private function __construct(
        public readonly string $etiqueta,
        public readonly string $titulo,
        public readonly string $texto,
        public readonly string $tono,
        public readonly string $icono,
        /** Para la tarjeta de Mis trámites: "Ahora: corrige lo observado." */
        public readonly string $corto,
        /** El estudiante tiene que hacer algo (corregir o pagar). */
        public readonly bool $leToca = false,
    ) {
    }

    public static function de(Expediente $expediente): self
    {
        $ultima = $expediente->relationLoaded('movimientos') ? $expediente->movimientos->sortBy('id_tramite_movimiento')->last()?->accion : null;
        $observada = $expediente->relationLoaded('evaluaciones')
            ? $expediente->evaluaciones->first(fn (Evaluacion $e) => $e->estado === EstadoEvaluacion::Observado)
            : null;
        $deuda = $expediente->relationLoaded('evaluaciones')
            ? $expediente->evaluaciones->first(fn (Evaluacion $e) => $e->estado === EstadoEvaluacion::ConDeuda)
            : null;
        $tipo = mb_strtolower($expediente->tipo->nombre);

        return match ($expediente->estado) {
            EstadoExpediente::Registrado => $ultima === AccionMovimiento::Subsanar
                ? new self('Ahora', 'Secretaría Académica revisará tu corrección',
                    'Enviaste tu corrección. No tienes que hacer nada más por ahora; te avisaremos por correo.',
                    'tono-azul', 'clock', 'Secretaría Académica revisa tu corrección.')
                : new self('Ahora', 'Secretaría Académica revisará tu solicitud',
                    'No tienes que hacer nada por ahora. Te avisaremos por correo cuando avance o si hay algo que corregir.',
                    'tono-azul', 'clock', 'Secretaría Académica revisará tu solicitud.'),
            EstadoExpediente::RevisionAcademica => $ultima === AccionMovimiento::Subsanar
                ? new self('Ahora', 'Coordinación Académica revisará tu corrección',
                    'Enviaste tu corrección. No tienes que hacer nada más por ahora; te avisaremos por correo.',
                    'tono-azul', 'clock', 'Coordinación Académica revisa tu corrección.')
                : new self('Ahora', 'Coordinación Académica revisa tus documentos',
                    'Comprueba que tu solicitud y tus documentos estén completos y correctos. Si hay algo que corregir, te avisaremos por correo.',
                    'tono-azul', 'clock', 'Coordinación Académica revisa tus documentos.'),
            EstadoExpediente::Observado => str_contains((string) $observada?->observacion, CarpetaDeIngreso::AVISO)
                ? new self('Tienes que entregar documentos',
                    ($observada?->area?->nombre ?? 'Un área').' observó tu solicitud',
                    'Lee lo que te piden, entrega los documentos en físico en la Escuela de Posgrado y avísalo aquí. Tu trámite continuará cuando lo revisen.',
                    'tono-rojo', 'badge-exclamation', 'entrega los documentos y avísalo en tu trámite.', true)
                : new self('Tienes que corregir',
                    ($observada?->area?->nombre ?? 'Un área').' observó tu solicitud',
                    'Lee lo que te piden y sube el documento corregido. Tu trámite continuará cuando lo revisen.',
                    'tono-rojo', 'badge-exclamation', 'corrige lo observado y envía el documento.', true),
            EstadoExpediente::RevisionPagos => $ultima === AccionMovimiento::AvisarPago
                ? new self('Ahora', 'Contabilidad revisará tu pago',
                    'Avisaste que ya pagaste. Contabilidad volverá a revisar tus pagos; te avisaremos por correo si falta algo.',
                    'tono-azul', 'clock', 'Contabilidad revisa tu pago.')
                : new self('Ahora', 'Contabilidad verifica tus pagos',
                    'Revisa que no tengas deudas con la Escuela de Posgrado. No tienes que hacer nada por ahora.',
                    'tono-azul', 'clock', 'Contabilidad verifica tus pagos.'),
            EstadoExpediente::ConDeuda => new self('Tienes que regularizar',
                $deuda?->monto_deuda !== null
                    ? 'Contabilidad encontró un saldo pendiente de S/ '.number_format((float) $deuda->monto_deuda, 2)
                    : 'Contabilidad encontró un saldo pendiente',
                "Tu {$tipo} se emitirá cuando lo regularices.",
                'tono-rojo', 'wallet', 'paga tu saldo pendiente y avisa a Contabilidad.', true),
            EstadoExpediente::EnInforme => new self('Ahora', 'Coordinación Académica emite su informe',
                'Tus revisiones están conformes. Con el informe, Secretaría generará tu constancia.',
                'tono-azul', 'clock', 'Coordinación Académica emite su informe.'),
            EstadoExpediente::PorEmitir => new self('Ahora', 'Secretaría Académica genera tu constancia',
                'Todo está en orden. Después la llevará a firma del director.',
                'tono-azul', 'clock', 'Secretaría Académica genera tu constancia.'),
            EstadoExpediente::Emitido => new self('Ahora', 'Tu constancia está en firma del director',
                'Te avisaremos por correo cuando esté firmada y lista para recoger.',
                'tono-azul', 'pen', 'tu constancia está en firma del director.'),
            EstadoExpediente::Listo => new self('¡Tu constancia está lista!', 'Recógela en Secretaría Académica',
                'Ya está firmada por el director. Lleva tu documento de identidad; si va otra persona, Secretaría anotará su nombre y documento.',
                'tono-verde', 'package', 'recógela en Secretaría Académica.'),
            EstadoExpediente::Entregado => new self('Finalizado', "Recibiste tu {$tipo}",
                'Se entregó el '.$expediente->entregado_at?->format('d/m/Y \a \l\a\s H:i')
                    .($expediente->entregado_a ? ' a '.$expediente->entregado_a : '').'.',
                'tono-verde', 'badge-check', 'el '.$expediente->entregado_at?->format('d/m/Y \a \l\a\s H:i').'.'),
            EstadoExpediente::Anulado => new self('Anulado', 'Este expediente fue anulado',
                'Tu pago quedó libre para una nueva solicitud. Si tienes dudas, comunícate con Secretaría Académica.',
                'tono-gris', 'x-circle', 'el '.$expediente->anulado_at?->format('d/m/Y').'. Tu pago quedó libre.'),
        };
    }

    /** Lo que va en negrita antes de la línea corta: "Ahora:", "Lista:", "Entregada" o "Anulado". */
    public function prefijo(Expediente $expediente): string
    {
        return match ($expediente->estado) {
            EstadoExpediente::Listo => 'Lista:',
            EstadoExpediente::Entregado => 'Entregada',
            EstadoExpediente::Anulado => 'Anulado',
            default => 'Ahora:',
        };
    }
}
