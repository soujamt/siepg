<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El cargo de quien ya está en el área por SIEPG se guarda en la misma tabla que las asignaciones hechas en el módulo. Sin distinguirlos,
 * al cambiarlo de área en SIEPG seguía entrando a las bandejas de la anterior solo por tener un cargo escrito.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tramite_area_usuario', function (Blueprint $table) {
            $table->boolean('por_siepg')->default(false)->after('cargo')
                ->comment('1: pertenece por su área administrativa de SIEPG y aquí solo se guarda su cargo; no lo asigna');
        });
    }

    public function down(): void
    {
        Schema::table('tramite_area_usuario', function (Blueprint $table) {
            $table->dropColumn('por_siepg');
        });
    }
};
