<?php

namespace App\Services\Tramite;

use App\Exceptions\Tramite\TramiteException;
use App\Mail\Tramite\CodigoDeRegistroMail;
use App\Models\Persona;
use App\Models\Tramite\ProgramaDeclarado;
use App\Models\Tramite\Registro;
use App\Models\UsuarioEstudiante;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * El registro corto: la cuenta de quien estudió en la Escuela antes de SIEPG y necesita una constancia.
 *
 * Lo que escribe se guarda aparte (Registro) hasta que confirma su correo con un código. Recién entonces tiene su ficha y su cuenta en
 * SIEPG, y el programa que declaró queda en una tabla del trámite. No se le crea una admisión: no aparece entre los admitidos ni en sus
 * matrículas, y Secretaría comprueba sus datos con su récord al recibir su primera solicitud (CuentaNueva).
 */
final class RegistroDeCuenta
{
    /** Cuánto sirve el código que le llega. */
    public const MINUTOS = 30;

    /** Cuántas veces puede equivocarse antes de tener que pedir otro. */
    public const INTENTOS = 5;

    /** La contraseña que elige, aquí y al recuperarla: bcrypt no lee más de 72. */
    public const CLAVE = [8, 72];

    /** Los días que se guarda un registro sin confirmar. */
    private const DIAS = 7;

    /** En su sesión, el registro que está por confirmar. */
    private const SESION = 'tramite.registro';

    /** Lo que SIEPG exige en cada ficha y aquí no se pregunta: "no cuenta con información", "sin registrar", "otro". */
    private const SIN_PREGUNTAR = [
        'fecha_nacimiento' => '1900-01-01',
        'direccion' => 'SIN REGISTRAR',
        'año_egreso' => 0,
        'centro_trabajo' => 'SIN REGISTRAR',
        'id_discapacidad' => 11,
        'id_estado_civil' => 1,
        'id_grado_academico' => 1,
        'id_universidad' => 25,
        'ubigeo_direccion' => 1893,
        'pais_direccion' => 'PERU',
        'ubigeo_nacimiento' => 1893,
        'pais_nacimiento' => 'PERU',
    ];

    /* ------------------------------------------------------------------ Lo que ya existe */

    /** Quien ya tiene ficha en SIEPG con ese número. */
    public static function conNumero(string $numero): ?Persona
    {
        return Persona::query()->where('numero_documento', $numero)->first();
    }

    /** El correo con el que ingresa, sin mostrarlo entero: "e•••••@tramite.test". Null si no tiene una cuenta. */
    public static function correoOculto(Persona $persona): ?string
    {
        $usuario = UsuarioEstudiante::query()->where('id_persona', $persona->id_persona)->value('usuario_estudiante');

        return $usuario === null ? null : mb_substr($usuario, 0, 1).'•••••'.(str_contains($usuario, '@') ? '@'.Str::afterLast($usuario, '@') : '');
    }

    public static function correoUsado(string $correo): bool
    {
        return UsuarioEstudiante::query()->where('usuario_estudiante', $correo)->exists();
    }

    /** Se equivocó de contraseña al ingresar, o no: si tiene un registro sin confirmar con ese correo y esa contraseña, es ese. */
    public static function sinConfirmar(string $correo, string $clave): ?Registro
    {
        return Registro::query()->where('correo', $correo)->latest('id_tramite_registro')->limit(5)->get()
            ->first(fn (Registro $registro) => Hash::check($clave, $registro->clave));
    }

    /* ------------------------------------------------------------------ El que tiene en curso */

    public static function recordar(Registro $registro): void
    {
        session()->put(self::SESION, $registro->getKey());
    }

    public static function enCurso(): ?Registro
    {
        return session()->has(self::SESION) ? Registro::query()->find(session(self::SESION)) : null;
    }

    public static function olvidar(): void
    {
        session()->forget(self::SESION);
    }

    /* ------------------------------------------------------------------ Los pasos */

    /**
     * Guarda lo que escribió y le envía el código.
     *
     * @param  array<string, mixed>  $datos  las columnas de Registro, con la contraseña todavía sin cifrar
     */
    public function empezar(array $datos): Registro
    {
        Registro::query()->where('created_at', '<', now()->subDays(self::DIAS))->delete();

        $registro = Registro::create(['clave' => Hash::make($datos['clave'])] + $datos);

        try {
            $this->enviarCodigo($registro);
        } catch (TramiteException $e) {
            $registro->delete();

            throw $e;
        }

        return $registro;
    }

    /** Le envía un código nuevo; el anterior deja de servir. */
    public function enviarCodigo(Registro $registro): void
    {
        $this->sinAbusar($registro);
        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        // Se envía ahora mismo y no por la cola: lo está esperando para seguir
        try {
            Mail::to($registro->correo)->send(new CodigoDeRegistroMail($registro->nombres, $codigo));
        } catch (Throwable $e) {
            report($e);

            throw new TramiteException('No pudimos enviarte el código. Revisa que tu correo esté bien escrito y vuelve a intentarlo en unos minutos.');
        }

        $registro->update(['verificacion' => self::huella($registro, $codigo), 'enviado_at' => now(), 'intentos' => 0]);
    }

    /** Lo escribió mal: el código que se envió a la otra dirección ya no sirve. */
    public function corregirCorreo(Registro $registro, string $correo): void
    {
        if ($correo !== $registro->correo) {
            $registro->update(['correo' => $correo, 'verificacion' => null, 'enviado_at' => null]);
        }

        $this->enviarCodigo($registro);
    }

    /** El código es el suyo: crea su ficha, su cuenta y el programa que declaró. */
    public function confirmar(Registro $registro, string $codigo): UsuarioEstudiante
    {
        $this->comprobar($registro, $codigo);

        return DB::transaction(function () use ($registro) {
            // Si hay otro registro con el mismo número confirmándose a la vez, espera aquí y ya encuentra la ficha que creó
            Registro::query()->where('numero_documento', $registro->numero_documento)->lockForUpdate()->get();

            if (self::conNumero($registro->numero_documento) !== null) {
                throw new TramiteException('Ya hay una cuenta con ese número.', 'numero');
            }

            if (self::correoUsado($registro->correo)) {
                throw new TramiteException('Este correo ya tiene una cuenta.', 'correo');
            }

            [$paterno, $materno, $nombres] = array_map(fn (string $dato) => mb_strtoupper(Str::squish($dato)), [$registro->apellido_paterno, $registro->apellido_materno, $registro->nombres]);
            $persona = Persona::create([
                'numero_documento' => $registro->numero_documento,
                'id_tipo_documento' => $registro->id_tipo_documento,
                'apellido_paterno' => $paterno,
                'apellido_materno' => $materno,
                'nombre' => $nombres,
                'nombre_completo' => Str::squish("{$paterno} {$materno} {$nombres}"),
                'id_genero' => $registro->id_genero,
                'correo' => $registro->correo,
                'celular' => $registro->celular,
            ] + self::SIN_PREGUNTAR);
            $cuenta = UsuarioEstudiante::create([
                'usuario_estudiante' => $registro->correo,
                'usuario_estudiante_password' => $registro->clave,
                'usuario_estudiante_creacion' => now(),
                'usuario_estudiante_estado' => 1,
                'id_persona' => $persona->id_persona,
            ]);

            // Pudo usarlo otra persona mientras tanto: entonces queda como uno que escribió
            $deLaLista = $registro->id_codigo_estudiante ? ListaDeCodigos::suyo($registro->codigo, $paterno, $materno, $nombres) : null;
            ListaDeCodigos::usar($deLaLista?->getKey());
            ProgramaDeclarado::create([
                'id_persona' => $persona->id_persona,
                'id_programa' => $registro->id_programa,
                'programa_escrito' => $registro->programa_escrito,
                'anio' => $registro->anio,
                'codigo' => $registro->codigo,
                'id_codigo_estudiante' => $deLaLista?->getKey(),
                'cuenta_nueva' => true,
            ]);
            $registro->delete();

            return $cuenta;
        });
    }

    /* ------------------------------------------------------------------ Apoyo */

    private function comprobar(Registro $registro, string $codigo): void
    {
        $noEs = 'Este código no es correcto o ya venció. Usa el del último correo.';

        if ($registro->verificacion === null || $registro->enviado_at?->lte(now()->subMinutes(self::MINUTOS)) !== false) {
            throw new TramiteException($noEs, 'codigo');
        }

        // Se cuenta antes de comparar: así no se pueden probar varios a la vez
        $leQuedaba = Registro::query()->whereKey($registro->getKey())->where('intentos', '<', self::INTENTOS)->increment('intentos');

        if ($leQuedaba && hash_equals($registro->verificacion, self::huella($registro, preg_replace('/\D/', '', $codigo)))) {
            return;
        }

        throw new TramiteException($registro->refresh()->intentos < self::INTENTOS ? $noEs : 'Ya probaste cinco veces y ese código dejó de servir. Pide otro con «Enviarlo otra vez».', 'codigo');
    }

    /** Uno por minuto; y en una hora, pocos a la misma dirección y desde el mismo lugar. */
    private function sinAbusar(Registro $registro): void
    {
        if ($registro->enviado_at?->gt(now()->subMinute())) {
            throw new TramiteException('Te enviamos uno hace un momento. Espera un minuto antes de pedir otro.');
        }

        foreach (['tramite-codigo:'.sha1($registro->correo) => 6, 'tramite-codigos:'.request()->ip() => 40] as $clave => $maximo) {
            if (RateLimiter::tooManyAttempts($clave, $maximo)) {
                throw new TramiteException('Ya te enviamos varios códigos. Espera una hora y pide otro.');
            }

            RateLimiter::hit($clave, 3600);
        }
    }

    /** Del código solo se guarda su huella, y es distinta en cada registro. */
    private static function huella(Registro $registro, string $codigo): string
    {
        return hash_hmac('sha256', "{$registro->getKey()}|{$codigo}", (string) config('app.key'));
    }
}
