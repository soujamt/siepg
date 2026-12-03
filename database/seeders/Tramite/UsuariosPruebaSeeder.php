<?php

namespace Database\Seeders\Tramite;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Usuarios de prueba del módulo de trámite: Secretaría, Contabilidad, Coordinación y un estudiante.
 * Solo se ejecuta en entorno local. Todos usan la contraseña PASSWORD: el personal ingresa por el login
 * de SIEPG y el estudiante (estudiante@tramite.test) por el de la plataforma.
 *
 *   php artisan db:seed --class="Database\Seeders\Tramite\UsuariosPruebaSeeder"
 *
 * Se crean como los crea Gestión de trabajadores: trabajador, su tipo (administrativo o coordinador),
 * y el usuario en estado asignado. Además quedan asignados a su área del trámite con un cargo.
 * El estudiante copia los datos no personales (ubigeo, universidad, programa...) del primer admitido de SIEPG,
 * con nombre, documento y correo de prueba, y queda admitido en el mismo programa.
 * Se puede ejecutar varias veces: salta los correos que ya existen.
 * Los correos usan el dominio reservado .test, así ningún aviso del módulo llega a una persona real.
 */
class UsuariosPruebaSeeder extends Seeder
{
    public const PASSWORD = 'Prueba.Tramite.2026';

    private const ESTUDIANTE = 'estudiante@tramite.test';

    private const TIPO_COORDINADOR = 2;

    private const TIPO_ADMINISTRATIVO = 3;

    private const USUARIOS = [
        'secretaria@tramite.test' => [
            'usuario' => 'SECRETARIA PRUEBA',
            'nombres' => 'Sara',
            'apellidos' => 'Prueba Secretaría',
            'documento' => '990000001',
            'tipo' => self::TIPO_ADMINISTRATIVO,
            'area_siepg' => 'SECRETARIA ACADEMICA',
            'area' => 'secretaria',
            'cargo' => 'Secretaria académica',
        ],
        'contabilidad@tramite.test' => [
            'usuario' => 'CONTABILIDAD PRUEBA',
            'nombres' => 'Carlos',
            'apellidos' => 'Prueba Contabilidad',
            'documento' => '990000002',
            'tipo' => self::TIPO_ADMINISTRATIVO,
            'area_siepg' => 'AREA CONTABLE',
            'area' => 'contabilidad',
            'cargo' => 'Contador',
        ],
        'coordinacion@tramite.test' => [
            'usuario' => 'COORDINACION PRUEBA',
            'nombres' => 'Carmen',
            'apellidos' => 'Prueba Coordinación',
            'documento' => '990000003',
            'tipo' => self::TIPO_COORDINADOR,
            'id_facultad' => 2, // Ciencias Económicas, Administrativas y Contables: la de más admitidos
            'area' => 'coordinacion',
            'cargo' => 'Coordinadora académica',
        ],
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->error('UsuariosPruebaSeeder solo se ejecuta en entorno local.');

            return;
        }

        $this->call(CatalogoSeeder::class);

        DB::transaction(function () {
            $areas = DB::table('tramite_area')->pluck('id_tramite_area', 'codigo');

            foreach (self::USUARIOS as $correo => $datos) {
                if (DB::table('usuario')->where('usuario_correo', $correo)->exists()) {
                    $this->command?->line("  {$correo} ya existe, se deja como está");

                    continue;
                }

                $idTrabajador = DB::table('trabajador')->insertGetId([
                    'trabajador_nombre' => $datos['nombres'],
                    'trabajador_apellido' => $datos['apellidos'],
                    'trabajador_nombre_completo' => $datos['nombres'].' '.$datos['apellidos'],
                    'trabajador_numero_documento' => $datos['documento'],
                    'trabajador_correo' => $correo,
                    'trabajador_direccion' => 'Pucallpa',
                    'id_grado_academico' => 3, // MAGISTER
                    'trabajador_estado' => 1,
                ]);

                if ($datos['tipo'] === self::TIPO_ADMINISTRATIVO) {
                    DB::table('administrativo')->insert([
                        'id_area_administrativo' => DB::table('area_administrativo')
                            ->where('area_administrativo', $datos['area_siepg'])
                            ->value('id_area_administrativo'),
                        'administrativo_estado' => 1,
                        'id_trabajador' => $idTrabajador,
                    ]);
                } else {
                    DB::table('coordinador')->insert([
                        'id_categoria_docente' => 5, // Sin Categoria
                        'coordinador_estado' => 1,
                        'id_facultad' => $datos['id_facultad'],
                        'id_trabajador' => $idTrabajador,
                    ]);
                }

                $idTrabajadorTipo = DB::table('trabajador_tipo_trabajador')->insertGetId([
                    'id_tipo_trabajador' => $datos['tipo'],
                    'id_trabajador' => $idTrabajador,
                    'trabajador_tipo_trabajador_estado' => 1,
                ]);

                $idUsuario = DB::table('usuario')->insertGetId([
                    'usuario_nombre' => $datos['usuario'],
                    'usuario_correo' => $correo,
                    'usuario_password' => Hash::make(self::PASSWORD),
                    'id_trabajador_tipo_trabajador' => $idTrabajadorTipo,
                    'usuario_estado' => 2, // Asignado
                ]);

                DB::table('tramite_area_usuario')->insert([
                    'id_tramite_area' => $areas[$datos['area']],
                    'id_usuario' => $idUsuario,
                    'cargo' => $datos['cargo'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $this->command?->info("  {$correo} creado (usuario {$idUsuario})");
            }

            $this->crearEstudiante();
        });
    }

    private function crearEstudiante(): void
    {
        if (DB::table('usuario_estudiante')->where('usuario_estudiante', self::ESTUDIANTE)->exists()) {
            $this->command?->line('  '.self::ESTUDIANTE.' ya existe, se deja como está');

            return;
        }

        $base = DB::table('admitido')->orderBy('id_admitido')->first();
        $persona = (array) DB::table('persona')->where('id_persona', $base->id_persona)->first();

        unset($persona['id_persona']);
        $idPersona = DB::table('persona')->insertGetId(array_merge($persona, [
            'numero_documento' => '990000004',
            'nombre' => 'ANA MARÍA',
            'apellido_paterno' => 'PRUEBA',
            'apellido_materno' => 'ESTUDIANTE',
            'nombre_completo' => 'ANA MARÍA PRUEBA ESTUDIANTE',
            'correo' => self::ESTUDIANTE,
            'correo_opcional' => null,
            'celular' => '900000004',
            'celular_opcional' => null,
        ]));

        DB::table('admitido')->insert([
            'admitido_codigo' => 'PRUEBA0004',
            'id_persona' => $idPersona,
            'id_programa_proceso' => $base->id_programa_proceso,
            'id_tipo_estudiante' => $base->id_tipo_estudiante,
            'admitido_estado' => 1,
        ]);

        $idUsuario = DB::table('usuario_estudiante')->insertGetId([
            'usuario_estudiante' => self::ESTUDIANTE,
            'usuario_estudiante_password' => Hash::make(self::PASSWORD),
            'usuario_estudiante_creacion' => now(),
            'usuario_estudiante_estado' => 1,
            'id_persona' => $idPersona,
        ]);

        $this->command?->info('  '.self::ESTUDIANTE." creado (usuario de la plataforma {$idUsuario})");
    }
}
