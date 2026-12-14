<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Flujo secuencial: Secretaría recibe → Coordinación hace la revisión académica → Contabilidad la revisión de
 * pagos (sin deuda o con deuda) → Coordinación hace el informe para Dirección → Secretaría emite.
 *
 * El estado en_evaluacion (las áreas revisaban en paralelo) se reparte entre revision_academica y
 * revision_pagos, según qué área aún no revisó. Se agregan el informe de Coordinación (informado_at y
 * informado_por) y el saldo que Contabilidad encuentra (monto_deuda).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tramite_expediente', function (Blueprint $table) {
            $table->timestamp('informado_at')->nullable()->after('conforme_at')->comment('Cuando Coordinación hizo el informe para Dirección');
            $table->integer('informado_por')->nullable()->after('informado_at');
            $table->foreign('informado_por')->references('id_usuario')->on('usuario');
        });

        Schema::table('tramite_evaluacion', function (Blueprint $table) {
            $table->string('estado', 20)->default('pendiente')->comment('pendiente, conforme, observado, con_deuda')->change();
            $table->decimal('monto_deuda', 10, 2)->nullable()->after('observacion')->comment('Saldo pendiente que encontró Contabilidad');
        });

        // Expedientes en evaluación: a la revisión del área que falta, en el orden de la ruta
        $pendiente = fn (string $area) => DB::table('tramite_evaluacion as v')
            ->join('tramite_area as a', 'a.id_tramite_area', '=', 'v.id_tramite_area')
            ->whereColumn('v.id_tramite_expediente', 'tramite_expediente.id_tramite_expediente')
            ->where('a.codigo', $area)
            ->where('v.estado', 'pendiente');

        DB::table('tramite_expediente')->where('estado', 'en_evaluacion')->whereExists($pendiente('coordinacion'))
            ->update(['estado' => 'revision_academica']);
        DB::table('tramite_expediente')->where('estado', 'en_evaluacion')->whereExists($pendiente('contabilidad'))
            ->update(['estado' => 'revision_pagos']);
        DB::table('tramite_expediente')->where('estado', 'en_evaluacion')->update(['estado' => 'en_informe']);

        // Los ya revisados por todas las áreas pasaron por el informe en el flujo anterior: se toma su fecha de conformidad
        DB::table('tramite_expediente')->whereNotNull('conforme_at')->update(['informado_at' => DB::raw('conforme_at')]);

        foreach (['estado_anterior', 'estado_nuevo'] as $columna) {
            DB::table('tramite_movimiento')->where($columna, 'en_evaluacion')->update([$columna => 'revision_academica']);
        }
    }

    public function down(): void
    {
        foreach (['tramite_expediente' => ['estado'], 'tramite_movimiento' => ['estado_anterior', 'estado_nuevo']] as $tabla => $columnas) {
            foreach ($columnas as $columna) {
                DB::table($tabla)->whereIn($columna, ['revision_academica', 'revision_pagos', 'con_deuda', 'en_informe'])
                    ->update([$columna => 'en_evaluacion']);
            }
        }

        DB::table('tramite_evaluacion')->where('estado', 'con_deuda')->update(['estado' => 'observado']);

        Schema::table('tramite_evaluacion', function (Blueprint $table) {
            $table->dropColumn('monto_deuda');
            $table->string('estado', 20)->default('pendiente')->comment('pendiente, conforme, observado')->change();
        });

        Schema::table('tramite_expediente', function (Blueprint $table) {
            $table->dropForeign(['informado_por']);
            $table->dropColumn(['informado_at', 'informado_por']);
        });
    }
};
