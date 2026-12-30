<?php

namespace Tests\Feature\Tramite;

use App\Models\CodigoEstudiante;
use App\Models\Persona;
use App\Models\Tramite\Expediente;
use App\Models\Tramite\Registro;
use App\Models\UsuarioEstudiante;
use App\Services\Tramite\Estudios;
use App\Services\Tramite\Identidad;
use App\Services\Tramite\ProgramasDeLaEscuela;
use App\Services\Tramite\RegistroDeCuenta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Cuentas creadas con el registro corto, con datos inventados. Los números de documento empiezan con 4199, que en la base local no usa nadie.
 */
trait PreparaCuentas
{
    /** Lo que alguien escribe en el registro (las columnas de Registro). Con 'programa_escrito', uno que no está en la lista. */
    private function suRegistro(array $datos = []): array
    {
        $programa = array_key_exists('programa_escrito', $datos) ? null : (int) array_key_first(ProgramasDeLaEscuela::nombres());

        return $datos + [
            'id_tipo_documento' => Identidad::DNI,
            'numero_documento' => '41990001',
            'apellido_paterno' => 'Prueba',
            'apellido_materno' => 'Ríos',
            'nombres' => 'Nadia',
            'id_genero' => 2,
            'id_programa' => $programa,
            'programa_escrito' => null,
            'anio' => 2014,
            'codigo' => '0009901X',
            'correo' => 'nadia@registro.test',
            'celular' => '900000101',
            'clave' => 'una-clave-de-prueba',
        ];
    }

    /** La cuenta ya creada, como si hubiera confirmado su correo. */
    private function cuentaNueva(array $datos = []): UsuarioEstudiante
    {
        $datos = $this->suRegistro($datos);
        $registro = Registro::create(['clave' => Hash::make($datos['clave']), 'enviado_at' => now()] + $datos);
        $registro->update(['verificacion' => hash_hmac('sha256', "{$registro->getKey()}|482016", (string) config('app.key'))]);

        return app(RegistroDeCuenta::class)->confirmar($registro, '482016');
    }

    /** Una solicitud suya de constancia de egresado, con su propio pago. */
    private function solicitudDe(UsuarioEstudiante $cuenta): Expediente
    {
        $pago = $this->pago(idPersona: $cuenta->id_persona);
        $pago->update(['pago_documento' => $cuenta->persona->numero_documento]);

        return $this->flujo->registrar($cuenta, $this->egresado, Estudios::dePersona($cuenta->id_persona)->firstOrFail(), $pago, $this->archivos());
    }

    /** Un código en la lista de la Escuela, a nombre de alguien. */
    private function enLaLista(string $codigo, string $nombre): CodigoEstudiante
    {
        $id = DB::table('codigo_estudiante')->insertGetId([
            'codigo_estudiante' => $codigo,
            'codigo_estudiante_nombre' => $nombre,
            'codigo_estudiante_estado' => 1,
        ]);

        return CodigoEstudiante::query()->findOrFail($id);
    }

    private function conNumero(string $numero): ?Persona
    {
        return Persona::query()->where('numero_documento', $numero)->first();
    }
}
