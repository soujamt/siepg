<?php

namespace Database\Seeders\Tramite;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogos iniciales del módulo de trámite: áreas, requisitos y los 4 tipos de constancia.
 *
 *   php artisan db:seed --class="Database\Seeders\Tramite\CatalogoSeeder"
 *
 * Se puede ejecutar varias veces: solo inserta los códigos que faltan y nunca cambia lo que
 * el administrador ya editó. Los tipos quedan inactivos hasta vincularles su concepto de pago.
 *
 * También agrega a SIEPG el área administrativa SECRETARIA ACADEMICA, si no existe: así, quien
 * se registre en esa área desde Gestión de trabajadores es Secretaría en el módulo.
 */
class CatalogoSeeder extends Seeder
{
    private const AREA_SIEPG_SECRETARIA = 'SECRETARIA ACADEMICA';

    private const AREAS = [
        // codigo => [nombre, evalua, área de SIEPG cuyos usuarios pertenecen a esta área]
        // El área de SIEPG es un id existente, o el nombre de una que se crea si falta.
        'secretaria' => ['Secretaría Académica', false, self::AREA_SIEPG_SECRETARIA],
        'coordinacion' => ['Coordinación Académica', true, null], // se asigna a mano en tramite_area_usuario
        'contabilidad' => ['Contabilidad', true, 1], // 1 = AREA CONTABLE
        'administracion' => ['Administración del módulo', false, 3], // 3 = AREA DE SOPORTE INFORMATICO, los administradores de SIEPG
    ];

    private const REQUISITOS = [
        // El módulo agrega solo que va en PDF y cuánto puede pesar
        'solicitud' => ['Solicitud simple', 'Firmada y dirigida al director de la Escuela de Posgrado.'],
        'record' => ['Récord académico', 'El de SIEPG o el oficial de la universidad. En los dos casos, con firma y sello.'],
        'dni' => ['Copia de DNI', 'Las dos caras en un solo PDF.'],
    ];

    private const TIPOS = [
        // codigo => [nombre, descripcion, requisitos, áreas que evalúan]
        'matricula' => [
            'Constancia de matrícula',
            'Acredita que estás matriculado en el semestre.',
            ['solicitud', 'record'],
            ['coordinacion'],
        ],
        'egresado' => [
            'Constancia de egresado',
            'Acredita que culminaste el plan de estudios de tu programa.',
            ['solicitud', 'record'],
            ['coordinacion', 'contabilidad'],
        ],
        'noadeudo' => [
            'Constancia de no adeudo',
            'Acredita que no tienes deudas con la Escuela de Posgrado.',
            ['solicitud', 'record'],
            ['contabilidad'],
        ],
        'estudios' => [
            'Constancia de estudios',
            'Acredita los estudios que cursaste en tu programa.',
            ['solicitud', 'record'],
            ['coordinacion'],
        ],
    ];

    /** codigo => [ícono, color]: el color identifica a la constancia en todo el módulo (Tipo::COLORES) */
    private const ESTILOS = [
        'matricula' => ['user-id-card', 'azul'],
        'egresado' => ['school', 'morado'],
        'noadeudo' => ['wallet', 'turquesa'],
        'estudios' => ['book-open', 'naranja'],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $ahora = now();

            foreach (self::AREAS as $codigo => [$nombre, $evalua, $areaSiepg]) {
                $this->insertarSiFalta('tramite_area', $codigo, [
                    'nombre' => $nombre,
                    'evalua' => $evalua,
                    'id_area_administrativo' => is_string($areaSiepg) ? fn () => $this->areaSiepg($areaSiepg) : $areaSiepg,
                    'activo' => true,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }

            foreach (self::REQUISITOS as $codigo => [$nombre, $descripcion]) {
                $this->insertarSiFalta('tramite_requisito', $codigo, [
                    'nombre' => $nombre,
                    'descripcion' => $descripcion,
                    'tamano_max_kb' => 5120,
                    'activo' => true,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }

            $areas = DB::table('tramite_area')->pluck('id_tramite_area', 'codigo');
            $requisitos = DB::table('tramite_requisito')->pluck('id_tramite_requisito', 'codigo');
            $orden = 0;

            foreach (self::TIPOS as $codigo => [$nombre, $descripcion, $requisitosTipo, $areasTipo]) {
                $orden++;
                $id = $this->insertarSiFalta('tramite_tipo', $codigo, [
                    'nombre' => $nombre,
                    'descripcion' => $descripcion,
                    'icono' => self::ESTILOS[$codigo][0],
                    'color' => self::ESTILOS[$codigo][1],
                    'id_concepto_pago' => null,
                    'activo' => false,
                    'orden' => $orden,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);

                // Solo para tipos recién creados: si ya existía, su configuración es del administrador
                if ($id === null) {
                    continue;
                }

                foreach (array_values($requisitosTipo) as $i => $requisito) {
                    DB::table('tramite_tipo_requisito')->insert([
                        'id_tramite_tipo' => $id,
                        'id_tramite_requisito' => $requisitos[$requisito],
                        'orden' => $i + 1,
                    ]);
                }

                foreach ($areasTipo as $area) {
                    DB::table('tramite_tipo_area')->insert([
                        'id_tramite_tipo' => $id,
                        'id_tramite_area' => $areas[$area],
                    ]);
                }
            }
        });
    }

    /**
     * Id del área administrativa de SIEPG con ese nombre; la crea activa si no existe.
     */
    private function areaSiepg(string $nombre): int
    {
        $id = DB::table('area_administrativo')->where('area_administrativo', $nombre)->value('id_area_administrativo');

        if ($id === null) {
            $id = DB::table('area_administrativo')->insertGetId([
                'area_administrativo' => $nombre,
                'area_administrativo_estado' => 1,
            ]);
            $this->command?->info("  area_administrativo: {$nombre} creada");
        }

        return $id;
    }

    /**
     * Inserta la fila si su código no existe. Devuelve el id nuevo, o null si ya estaba.
     * Un valor que sea una función se calcula solo al insertar.
     */
    private function insertarSiFalta(string $tabla, string $codigo, array $datos): ?int
    {
        if (DB::table($tabla)->where('codigo', $codigo)->exists()) {
            $this->command?->line("  {$tabla}: {$codigo} ya existe, se deja como está");

            return null;
        }

        $datos = array_map(fn ($valor) => $valor instanceof \Closure ? $valor() : $valor, $datos);
        $id = DB::table($tabla)->insertGetId(['codigo' => $codigo] + $datos);
        $this->command?->info("  {$tabla}: {$codigo} creado");

        return $id;
    }
}
