<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usuarios de SIEPG asignados a un área del trámite, con el cargo que se muestra al evaluar.
 * Sirve para quienes no tienen el área en SIEPG (Secretaría) o para coordinadores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramite_area_usuario', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->unsignedInteger('id_tramite_area');
            $table->integer('id_usuario');
            $table->string('cargo', 150)->nullable()->comment('Ej.: Coordinador académico; queda registrado en cada evaluación');
            $table->timestamps();

            $table->primary(['id_tramite_area', 'id_usuario']);
            $table->index('id_usuario');
            $table->foreign('id_tramite_area')->references('id_tramite_area')->on('tramite_area')->cascadeOnDelete();
            $table->foreign('id_usuario')->references('id_usuario')->on('usuario')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tramite_area_usuario');
    }
};
