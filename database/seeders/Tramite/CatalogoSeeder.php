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
 */
class CatalogoSeeder extends Seeder
{
    private const AREAS = [
        // codigo => [nombre, evalua, id_area_administrativo de SIEPG]
        'secretaria' => ['Secretaría Académica', false, null],
        'coordinacion' => ['Coordinación Académica', true, null],
        'contabilidad' => ['Contabilidad', true, 1], // 1 = AREA CONTABLE
    ];

    private const REQUISITOS = [
        'solicitud' => ['Solicitud simple', 'Dirigida al director y firmada. PDF de hasta 5 MB.'],
        'record' => ['Récord académico', 'El que genera SIEPG en tu plataforma o el que emite la universidad. PDF de hasta 5 MB.'],
        'dni' => ['Copia de DNI', 'Ambas caras en un solo PDF de hasta 5 MB.'],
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

    public function run(): void
    {
        DB::transaction(function () {
            $ahora = now();

            foreach (self::AREAS as $codigo => [$nombre, $evalua, $idAreaSiepg]) {
                $this->insertarSiFalta('tramite_area', $codigo, [
                    'nombre' => $nombre,
                    'evalua' => $evalua,
                    'id_area_administrativo' => $idAreaSiepg,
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
     * Inserta la fila si su código no existe. Devuelve el id nuevo, o null si ya estaba.
     */
    private function insertarSiFalta(string $tabla, string $codigo, array $datos): ?int
    {
        if (DB::table($tabla)->where('codigo', $codigo)->exists()) {
            $this->command?->line("  {$tabla}: {$codigo} ya existe, se deja como está");

            return null;
        }

        $id = DB::table($tabla)->insertGetId(['codigo' => $codigo] + $datos);
        $this->command?->info("  {$tabla}: {$codigo} creado");

        return $id;
    }
}
