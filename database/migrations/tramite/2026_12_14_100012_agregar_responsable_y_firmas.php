<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Responsable de cada área y firmas (acordado con la EPG el 11/12/2026).
 *
 * El responsable firma los informes de su área, aunque los genere otra persona. Su firma es una imagen opcional
 * que cargan Administración o el superadministrador de SIEPG: sin ella, los informes se firman a mano. La constancia
 * no lleva firma escaneada: la firma a mano el director.
 *
 * La firma es de la persona, no del área (tramite_firma): si cambia el responsable, el nuevo necesita la suya.
 * La imagen va al disco privado "tramite", sin enlace público.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tramite_area', function (Blueprint $table) {
            $table->integer('id_usuario_responsable')->nullable()->after('id_area_administrativo')
                ->comment('Firma los informes del área, aunque los genere otra persona');

            $table->foreign('id_usuario_responsable')->references('id_usuario')->on('usuario')->nullOnDelete();
        });

        Schema::create('tramite_firma', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->increments('id_tramite_firma');
            $table->integer('id_usuario')->unique();
            $table->string('ruta', 255)->comment('PNG sin fondo en el disco privado tramite');
            $table->unsignedSmallInteger('ancho');
            $table->unsignedSmallInteger('alto');
            $table->unsignedInteger('tamano')->comment('En bytes');
            $table->integer('cargado_por')->comment('Quien la cargó: Administración o el superadministrador');
            $table->timestamps();

            $table->foreign('id_usuario')->references('id_usuario')->on('usuario')->cascadeOnDelete();
            $table->foreign('cargado_por')->references('id_usuario')->on('usuario');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tramite_firma');

        Schema::table('tramite_area', function (Blueprint $table) {
            $table->dropForeign(['id_usuario_responsable']);
            $table->dropColumn('id_usuario_responsable');
        });
    }
};
