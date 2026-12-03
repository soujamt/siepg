<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expediente: una solicitud de constancia de un estudiante.
 *
 * Estados (estado):
 *   registrado     el estudiante lo envió; espera que Secretaría lo reciba
 *   en_evaluacion  Secretaría lo recibió y lo derivó a las áreas del tipo
 *   observado      un área (o Secretaría al recibir) lo observó; espera que el estudiante corrija
 *   por_emitir     todas las áreas dieron conformidad
 *   emitido        Secretaría generó la constancia en PDF
 *   listo          firmada por el director; el estudiante puede recogerla
 *   entregado      entregada; expediente finalizado
 *   anulado        anulado por Secretaría, con motivo
 *
 * Cada pago de SIEPG respalda a un solo expediente (id_pago único), así un voucher no se usa dos veces.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramite_expediente', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->increments('id_tramite_expediente');
            $table->string('codigo', 20)->unique()->comment('EXP-2026-0001');
            $table->unsignedSmallInteger('anio');
            $table->unsignedInteger('correlativo');

            $table->unsignedInteger('id_tramite_tipo');
            $table->integer('id_persona');
            $table->integer('id_admitido')->comment('Programa del estudiante por el que pide la constancia');
            $table->integer('id_pago');
            $table->decimal('monto', 10, 2)->comment('Costo del concepto al registrar; no cambia si luego sube el precio');
            $table->string('estado', 20)->default('registrado');
            $table->string('comentario', 500)->nullable()->comment('Nota opcional del estudiante');

            $table->timestamp('recibido_at')->nullable();
            $table->integer('recibido_por')->nullable();
            $table->timestamp('conforme_at')->nullable()->comment('Cuando la última área dio conformidad');
            $table->timestamp('emitido_at')->nullable();
            $table->timestamp('firmado_at')->nullable();
            $table->integer('firmado_por')->nullable()->comment('Quien registró la firma del director');
            $table->timestamp('entregado_at')->nullable();
            $table->integer('entregado_por')->nullable();
            $table->string('entregado_a', 150)->nullable()->comment('Quien recogió: el estudiante o un tercero con carta poder');
            $table->timestamp('anulado_at')->nullable();
            $table->integer('anulado_por')->nullable();
            $table->string('motivo_anulacion', 500)->nullable();
            $table->timestamps();

            $table->unique(['anio', 'correlativo']);
            $table->unique('id_pago');
            $table->index('estado');
            $table->index('id_persona');
            $table->index(['id_tramite_tipo', 'estado']);

            $table->foreign('id_tramite_tipo')->references('id_tramite_tipo')->on('tramite_tipo');
            $table->foreign('id_persona')->references('id_persona')->on('persona');
            $table->foreign('id_admitido')->references('id_admitido')->on('admitido');
            $table->foreign('id_pago')->references('id_pago')->on('pago');
            $table->foreign('recibido_por')->references('id_usuario')->on('usuario');
            $table->foreign('firmado_por')->references('id_usuario')->on('usuario');
            $table->foreign('entregado_por')->references('id_usuario')->on('usuario');
            $table->foreign('anulado_por')->references('id_usuario')->on('usuario');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tramite_expediente');
    }
};
