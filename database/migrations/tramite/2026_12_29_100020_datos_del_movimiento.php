<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lo que se pidió, se respondió o se generó en cada paso, para decirlo con otras palabras al personal y al estudiante
 * (App\Services\Tramite\Historial) y para que la corrección pida solo lo observado (App\Services\Tramite\Pedido).
 * La descripción sigue siendo el texto completo del paso.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tramite_movimiento', function (Blueprint $table) {
            $table->json('datos')->nullable()->after('descripcion')->comment('Datos del paso, según la acción: documentos pedidos o entregados, comentario, número generado');
        });
    }

    public function down(): void
    {
        Schema::table('tramite_movimiento', function (Blueprint $table) {
            $table->dropColumn('datos');
        });
    }
};
