<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Para qué trámite pide el estudiante la constancia (reingreso, retiro, examen de subsanación...), si lo dice. Va en
 * el asunto, la conclusión y la recomendación del informe para Dirección, como en los informes de la Escuela de Posgrado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tramite_expediente', function (Blueprint $table) {
            $table->string('finalidad', 150)->nullable()->after('comentario')->comment('Para qué trámite pide la constancia; opcional');
        });
    }

    public function down(): void
    {
        Schema::table('tramite_expediente', function (Blueprint $table) {
            $table->dropColumn('finalidad');
        });
    }
};
