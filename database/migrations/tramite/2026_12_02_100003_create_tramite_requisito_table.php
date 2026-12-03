<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documentos que el estudiante adjunta (solicitud simple, récord académico...).
 * El voucher no es un requisito de archivo: todo expediente usa un pago ya validado (tramite_expediente.id_pago).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramite_requisito', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->increments('id_tramite_requisito');
            $table->string('codigo', 30)->unique();
            $table->string('nombre', 100);
            $table->string('descripcion', 255)->nullable()->comment('Ayuda que ve el estudiante al adjuntar');
            $table->unsignedSmallInteger('tamano_max_kb')->default(5120);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tramite_requisito');
    }
};
