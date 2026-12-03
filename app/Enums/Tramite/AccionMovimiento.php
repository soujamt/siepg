<?php

namespace App\Enums\Tramite;

/**
 * Acción registrada en el historial del expediente (tramite_movimiento.accion).
 */
enum AccionMovimiento: string
{
    case Registrar = 'registrar';
    case Recibir = 'recibir';
    case Observar = 'observar';
    case Conformidad = 'conformidad';
    case Subsanar = 'subsanar';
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
            self::Conformidad => 'Conformidad',
            self::Subsanar => 'Subsanación',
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
            self::Registrar, self::Emitir => 'primary',
            self::Recibir => 'info',
            self::Observar => 'danger',
            self::Conformidad, self::Entregar => 'success',
            self::Firmar => 'info',
            self::Subsanar => 'warning',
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
            self::Conformidad => 'check-circle',
            self::Subsanar => 'edit',
            self::Emitir => 'file-detail',
            self::Firmar => 'pencil',
            self::Entregar => 'user-check',
            self::Anular => 'minus-circle',
        };
    }
}
