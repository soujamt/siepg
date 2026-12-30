<?php

namespace App\Enums\Tramite;

/**
 * Acción registrada en el historial del expediente (tramite_movimiento.accion).
 * Conformidad es del flujo anterior, en que las áreas revisaban en paralelo: queda para el historial.
 */
enum AccionMovimiento: string
{
    case Registrar = 'registrar';
    case Recibir = 'recibir';
    case CorregirDatos = 'corregir_datos';
    case Observar = 'observar';
    case Subsanar = 'subsanar';
    case Aprobar = 'aprobar';
    case SinDeuda = 'sin_deuda';
    case ConDeuda = 'con_deuda';
    case AvisarPago = 'avisar_pago';
    case Informar = 'informar';
    case Conformidad = 'conformidad';
    case Emitir = 'emitir';
    case Firmar = 'firmar';
    case Entregar = 'entregar';
    case Anular = 'anular';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Registrar => 'Registro',
            self::Recibir => 'Recepción',
            self::CorregirDatos => 'Corrección de datos',
            self::Observar => 'Observación',
            self::Subsanar => 'Subsanación',
            self::Aprobar => 'Revisión académica aprobada',
            self::SinDeuda => 'Revisión de pagos: sin deuda',
            self::ConDeuda => 'Revisión de pagos: con deuda',
            self::AvisarPago => 'Aviso de pago',
            self::Informar => 'Informe para Dirección',
            self::Conformidad => 'Conformidad',
            self::Emitir => 'Emisión',
            self::Firmar => 'Firma',
            self::Entregar => 'Entrega',
            self::Anular => 'Anulación',
        };
    }
}
