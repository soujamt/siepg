<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial del expediente: cada acción, quién la hizo y cuándo. Solo se insertan filas, nunca se editan.
 * Lo hace el personal (id_usuario) o el estudiante (id_usuario_estudiante); actor guarda el nombre
 * tal como era en ese momento, para que el historial no cambie si luego cambia el usuario.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramite_movimiento', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->increments('id_tramite_movimiento');
            $table->unsignedInteger('id_tramite_expediente');
            $table->string('accion', 30)->comment('registrar, recibir, observar, conformidad, subsanar, emitir, firmar, entregar, anular');
            $table->string('estado_anterior', 20)->nullable();
            $table->string('estado_nuevo', 20)->nullable();
            $table->unsignedInteger('id_tramite_area')->nullable();
            $table->text('descripcion');
            $table->integer('id_usuario')->nullable();
            $table->integer('id_usuario_estudiante')->nullable();
            $table->string('actor', 255);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['id_tramite_expediente', 'created_at']);
            $table->foreign('id_tramite_expediente')->references('id_tramite_expediente')->on('tramite_expediente')->cascadeOnDelete();
            $table->foreign('id_tramite_area')->references('id_tramite_area')->on('tramite_area');
            $table->foreign('id_usuario')->references('id_usuario')->on('usuario');
            $table->foreign('id_usuario_estudiante')->references('id_usuario_estudiante')->on('usuario_estudiante');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tramite_movimiento');
    }
};
