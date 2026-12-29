<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El reingreso guarda el grupo que eligió Posgrado y hasta cuándo puede matricularse el alumno en lo que le falta del ciclo I.
 * Los reingresos anteriores quedan en null y siguen funcionando como antes.
 *
 *   php artisan migrate --path=database/migrations/reingreso
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reingreso', function (Blueprint $table) {
            $table->integer('id_programa_proceso_grupo')->nullable()->after('id_programa_proceso_antiguo')->index();
            $table->date('reingreso_fecha_limite')->nullable()->after('reingreso_fecha_creacion');
        });
    }

    public function down(): void
    {
        Schema::table('reingreso', function (Blueprint $table) {
            $table->dropColumn(['id_programa_proceso_grupo', 'reingreso_fecha_limite']);
        });
    }
};
