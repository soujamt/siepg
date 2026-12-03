<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Al anular un expediente, su pago queda libre para otra solicitud (acordado con la EPG el 03/12/2026).
 *
 * El expediente anulado conserva su id_pago, para el historial. La regla "un pago, una sola solicitud vigente"
 * pasa del índice único de id_pago a uno sobre id_pago_vigente: una columna calculada que vale id_pago mientras
 * el expediente no esté anulado y NULL cuando lo está (un índice único admite varios NULL). Así la base de datos
 * sigue frenando a dos solicitudes que usan el mismo pago a la vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tramite_expediente', function (Blueprint $table) {
            $table->integer('id_pago_vigente')->nullable()->after('id_pago')
                ->storedAs("IF(estado = 'anulado', NULL, id_pago)")
                ->comment('id_pago mientras el expediente no esté anulado');

            // La llave foránea de id_pago necesita un índice propio antes de quitar el único
            $table->index('id_pago');
            $table->unique('id_pago_vigente');
            $table->dropUnique(['id_pago']);
        });
    }

    public function down(): void
    {
        Schema::table('tramite_expediente', function (Blueprint $table) {
            $table->unique('id_pago');
            $table->dropUnique(['id_pago_vigente']);
            $table->dropIndex(['id_pago']);
            $table->dropColumn('id_pago_vigente');
        });
    }
};
