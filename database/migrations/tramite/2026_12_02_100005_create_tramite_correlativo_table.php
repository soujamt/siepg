<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Último número usado por serie y año (expediente, constancia).
 * Se lee con bloqueo (lockForUpdate) dentro de una transacción para que dos personas nunca reciban el mismo número.
 * Para continuar la numeración manual que ya lleve Secretaría, basta con fijar "ultimo" del año.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramite_correlativo', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->string('serie', 20)->comment('expediente o constancia');
            $table->unsignedSmallInteger('anio');
            $table->unsignedInteger('ultimo')->default(0);
            $table->timestamps();

            $table->primary(['serie', 'anio']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tramite_correlativo');
    }
};
