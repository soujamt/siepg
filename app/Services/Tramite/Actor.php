<?php

namespace App\Services\Tramite;

use App\Models\Usuario;
use App\Models\UsuarioEstudiante;

/**
 * Quién hace una acción del trámite: alguien del personal (Usuario) o un estudiante (UsuarioEstudiante).
 * Guarda el nombre tal como es hoy, para el historial.
 */
final class Actor
{
    private function __construct(
        public readonly string $nombre,
        public readonly ?Usuario $usuario = null,
        public readonly ?UsuarioEstudiante $estudiante = null,
    ) {
    }

    public static function personal(Usuario $usuario): self
    {
        $nombre = trim((string) $usuario->trabajador_tipo_trabajador?->trabajador?->trabajador_nombre_completo);

        return new self($nombre !== '' ? $nombre : $usuario->usuario_nombre, usuario: $usuario);
    }

    public static function estudiante(UsuarioEstudiante $estudiante): self
    {
        $nombre = trim((string) $estudiante->persona?->nombre_completo);

        return new self($nombre !== '' ? $nombre : $estudiante->usuario_estudiante, estudiante: $estudiante);
    }

    /** Columnas de tramite_movimiento que identifican al actor. */
    public function columnasMovimiento(): array
    {
        return [
            'id_usuario' => $this->usuario?->id_usuario,
            'id_usuario_estudiante' => $this->estudiante?->id_usuario_estudiante,
            'actor' => mb_substr($this->nombre, 0, 255),
        ];
    }
}
