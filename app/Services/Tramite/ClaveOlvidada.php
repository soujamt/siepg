<?php

namespace App\Services\Tramite;

use App\Exceptions\Tramite\TramiteException;
use App\Mail\Tramite\ClaveNuevaMail;
use App\Models\Tramite\EnlaceClave;
use App\Models\UsuarioEstudiante;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Quien olvidó la contraseña de su Plataforma crea otra con un enlace que le llega a su correo. Sirve una hora y una sola vez, y el último
 * que pide reemplaza al anterior. Nunca se dice si un correo tiene cuenta.
 */
final class ClaveOlvidada
{
    public const MINUTOS = 60;

    /** Si hay una cuenta con ese correo, le envía el enlace; si no, no pasa nada. */
    public function pedir(string $correo): void
    {
        $cuenta = UsuarioEstudiante::query()->where('usuario_estudiante', $correo)->first();

        // Dos cuentas de SIEPG tienen por usuario algo que no es un correo
        if ($cuenta === null || filter_var($cuenta->usuario_estudiante, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        // Uno por minuto: el que se acaba de enviar sigue sirviendo
        if (EnlaceClave::query()->find($cuenta->getKey())?->enviado_at?->gt(now()->subMinute())) {
            return;
        }

        $token = Str::random(64);
        EnlaceClave::query()->updateOrCreate([$cuenta->getKeyName() => $cuenta->getKey()], ['huella' => hash('sha256', $token), 'enviado_at' => now()]);

        // Después de responder: si la página tardara más cuando hay una cuenta, se sabría que la hay. Tampoco va por la cola, que lo guardaría
        $correo = new ClaveNuevaMail($cuenta->persona, route('tramite.cuenta.clave', $token));
        app()->terminating(fn () => rescue(fn () => Mail::to($cuenta->usuario_estudiante)->send($correo)));
    }

    /** La cuenta de un enlace que todavía sirve. */
    public function cuenta(string $token): ?UsuarioEstudiante
    {
        return EnlaceClave::query()
            ->where('huella', hash('sha256', $token))
            ->where('enviado_at', '>', now()->subMinutes(self::MINUTOS))
            ->first()?->cuenta;
    }

    public function guardar(string $token, string $clave): UsuarioEstudiante
    {
        $cuenta = $this->cuenta($token);

        // Quien logra borrarlo es quien lo usa: con dos pestañas a la vez, solo una
        if ($cuenta === null || EnlaceClave::query()->where('huella', hash('sha256', $token))->delete() === 0) {
            throw new TramiteException('Este enlace ya no sirve.');
        }

        $cuenta->update(['usuario_estudiante_password' => Hash::make($clave)]);

        return $cuenta;
    }
}
