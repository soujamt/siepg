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

    /** Color de Metronic para la línea de tiempo del historial */
    public function color(): string
    {
        return match ($this) {
            self::Registrar, self::Emitir, self::Informar => 'primary',
            self::Recibir, self::Firmar => 'info',
            self::Observar, self::ConDeuda => 'danger',
            self::Aprobar, self::SinDeuda, self::Conformidad, self::Entregar => 'success',
            self::Subsanar, self::AvisarPago => 'warning',
            self::Anular => 'secondary',
        };
    }

    /** Boxicons, para <x-tramite.icon> */
    public function icono(): string
    {
        return match ($this) {
            self::Registrar => 'file-plus',
            self::Recibir => 'clipboard-check',
            self::Observar => 'x-circle',
            self::Subsanar => 'edit',
            self::Aprobar, self::Conformidad => 'check-circle',
            self::SinDeuda, self::ConDeuda => 'wallet',
            self::AvisarPago => 'paper-plane',
            self::Informar => 'file-detail',
            self::Emitir => 'file-detail',
            self::Firmar => 'pencil',
            self::Entregar => 'user-check',
            self::Anular => 'minus-circle',
        };
    }
}
