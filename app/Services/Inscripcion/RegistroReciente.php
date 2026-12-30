<?php

namespace App\Services\Inscripcion;

/**
 * Registro recién hecho en este navegador, en /posgrado/registro (alumnos), /posgrado/registro-docente o
 * /inscripcion/registro (admisión).
 *
 * La página final muestra el usuario y la contraseña inicial (en la admisión, dentro de la ficha), y la
 * ruta previa los envía por correo. Por eso solo las usa el navegador que acaba de registrarse, durante
 * unos minutos, y el correo sale una sola vez.
 */
final class RegistroReciente
{
    public const ALUMNO = 'posgrado.registro_alumno';

    public const DOCENTE = 'posgrado.registro_docente';

    public const INSCRIPCION = 'inscripcion.registro';

    public const MINUTOS = 30;

    /**
     * Lo llama el componente de registro al guardar.
     *
     * @param  array<string, int|bool>  $ids  id_persona (alumno), id_trabajador e id_docente (docente), o
     *                                        id_inscripcion y ver_ficha (admisión)
     */
    public static function recordar(string $registro, array $ids): void
    {
        session()->put($registro, $ids + [
            'hasta' => now()->addMinutes(self::MINUTOS)->getTimestamp(),
            'correo_pendiente' => true,
        ]);
    }

    /** El registro de este navegador si es de ese $campo = $id y no ha vencido; si no, null. */
    public static function de(string $registro, string $campo, $id): ?array
    {
        $datos = session($registro);

        if (! is_array($datos)
            || (string) ($datos[$campo] ?? '') !== (string) $id
            || ($datos['hasta'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        return $datos;
    }

    /** true solo la primera vez: el correo con las credenciales no se repite si recarga o vuelve atrás. */
    public static function tomarCorreo(string $registro): bool
    {
        if (! session($registro.'.correo_pendiente')) {
            return false;
        }

        session()->put($registro.'.correo_pendiente', false);

        return true;
    }
}
