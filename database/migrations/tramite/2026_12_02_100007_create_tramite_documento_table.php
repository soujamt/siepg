<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Archivos que adjunta el estudiante, uno por requisito. Al subsanar se agrega una versión nueva
 * y la anterior queda con vigente = 0, para que las áreas vean qué cambió.
 * Los archivos van en un disco privado; ruta es relativa a ese disco y solo se sirven con permiso.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramite_documento', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->increments('id_tramite_documento');
            $table->unsignedInteger('id_tramite_expediente');
            $table->unsignedInteger('id_tramite_requisito');
            $table->unsignedTinyInteger('version')->default(1);
            $table->boolean('vigente')->default(true);
            $table->string('nombre_original', 255);
            $table->string('ruta', 500);
            $table->string('mime', 100);
            $table->unsignedInteger('tamano')->comment('Bytes');
            $table->char('hash', 64)->nullable()->comment('SHA-256 del archivo');
            $table->timestamps();

            $table->unique(['id_tramite_expediente', 'id_tramite_requisito', 'version'], 'tramite_documento_version_unique');
            $table->index(['id_tramite_expediente', 'vigente']);
            $table->foreign('id_tramite_expediente')->references('id_tramite_expediente')->on('tramite_expediente')->cascadeOnDelete();
            $table->foreign('id_tramite_requisito')->references('id_tramite_requisito')->on('tramite_requisito');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tramite_documento');
    }
};
