<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de constancia. El costo no se guarda aquí: se toma del concepto de pago de SIEPG vinculado,
 * el mismo que valida el voucher. Un tipo sin concepto no puede activarse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramite_tipo', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->increments('id_tramite_tipo');
            $table->string('codigo', 30)->unique()->comment('matricula, egresado, noadeudo, estudios; también elige la plantilla del PDF');
            $table->string('nombre', 150);
            $table->string('descripcion', 500)->nullable();
            $table->integer('id_concepto_pago')->nullable();
            $table->boolean('activo')->default(false)->comment('1 si los estudiantes pueden pedirla');
            $table->unsignedTinyInteger('orden')->default(0);
            $table->timestamps();

            $table->foreign('id_concepto_pago')->references('id_concepto_pago')->on('concepto_pago');
        });

        // Requisitos de archivo que pide cada tipo
        Schema::create('tramite_tipo_requisito', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->unsignedInteger('id_tramite_tipo');
            $table->unsignedInteger('id_tramite_requisito');
            $table->unsignedTinyInteger('orden')->default(0);

            $table->primary(['id_tramite_tipo', 'id_tramite_requisito']);
            $table->foreign('id_tramite_tipo')->references('id_tramite_tipo')->on('tramite_tipo')->cascadeOnDelete();
            $table->foreign('id_tramite_requisito')->references('id_tramite_requisito')->on('tramite_requisito');
        });

        // Áreas que evalúan cada tipo (en paralelo)
        Schema::create('tramite_tipo_area', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->unsignedInteger('id_tramite_tipo');
            $table->unsignedInteger('id_tramite_area');

            $table->primary(['id_tramite_tipo', 'id_tramite_area']);
            $table->foreign('id_tramite_tipo')->references('id_tramite_tipo')->on('tramite_tipo')->cascadeOnDelete();
            $table->foreign('id_tramite_area')->references('id_tramite_area')->on('tramite_area');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tramite_tipo_area');
        Schema::dropIfExists('tramite_tipo_requisito');
        Schema::dropIfExists('tramite_tipo');
    }
};
