<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Situación actual de cada área sobre un expediente: pendiente, conforme u observado.
 * Al recibir, Secretaría crea una fila por cada área del tipo. Si Secretaría observa al recibir,
 * usa su propia fila. Al subsanar, las filas observadas vuelven a pendiente; las conformes no se repiten.
 * El detalle de cada cambio queda en tramite_movimiento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramite_evaluacion', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->increments('id_tramite_evaluacion');
            $table->unsignedInteger('id_tramite_expediente');
            $table->unsignedInteger('id_tramite_area');
            $table->string('estado', 20)->default('pendiente')->comment('pendiente, conforme, observado');
            $table->text('observacion')->nullable()->comment('Última observación, la que ve el estudiante');
            $table->unsignedTinyInteger('veces_observado')->default(0);
            $table->integer('id_usuario')->nullable()->comment('Quien evaluó por última vez');
            $table->string('cargo', 150)->nullable()->comment('Cargo de quien evaluó, tal como era ese día');
            $table->timestamp('evaluado_at')->nullable();
            $table->timestamps();

            $table->unique(['id_tramite_expediente', 'id_tramite_area']);
            $table->index(['id_tramite_area', 'estado']);
            $table->foreign('id_tramite_expediente')->references('id_tramite_expediente')->on('tramite_expediente')->cascadeOnDelete();
            $table->foreign('id_tramite_area')->references('id_tramite_area')->on('tramite_area');
            $table->foreign('id_usuario')->references('id_usuario')->on('usuario');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tramite_evaluacion');
    }
};
