<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Constancia emitida para un expediente, con su número correlativo por año (039-2026-EPG).
 * El PDF va en el disco privado; ruta_pdf es relativa a ese disco.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramite_constancia', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->increments('id_tramite_constancia');
            $table->unsignedInteger('id_tramite_expediente');
            $table->unsignedSmallInteger('anio');
            $table->unsignedInteger('correlativo');
            $table->string('numero', 30)->unique()->comment('039-2026-EPG');
            $table->string('ruta_pdf', 500)->nullable();
            $table->integer('emitido_por');
            $table->timestamps();

            $table->unique('id_tramite_expediente');
            $table->unique(['anio', 'correlativo']);
            $table->foreign('id_tramite_expediente')->references('id_tramite_expediente')->on('tramite_expediente');
            $table->foreign('emitido_por')->references('id_usuario')->on('usuario');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tramite_constancia');
    }
};
