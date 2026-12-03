<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo de trámite documentario.
 * Estas migraciones están en database/migrations/tramite y solo se ejecutan con:
 *   php artisan migrate --path=database/migrations/tramite
 * Las tablas del módulo usan utf8mb4_spanish_ci, como la mayoría de tablas de SIEPG (persona, pago, usuario...).
 *
 * Áreas que participan en el trámite: Secretaría recibe y emite; Coordinación y Contabilidad evalúan.
 * Un usuario pertenece a un área si está asignado en tramite_area_usuario o si su área de SIEPG
 * (administrativo.id_area_administrativo) es la vinculada aquí.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramite_area', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->increments('id_tramite_area');
            $table->string('codigo', 30)->unique()->comment('secretaria, coordinacion, contabilidad');
            $table->string('nombre', 100);
            $table->boolean('evalua')->default(false)->comment('1 si revisa expedientes y da conformidad u observa');
            $table->integer('id_area_administrativo')->nullable()->comment('Área de SIEPG cuyos usuarios pertenecen a esta área');
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->foreign('id_area_administrativo')->references('id_area_administrativo')->on('area_administrativo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tramite_area');
    }
};
