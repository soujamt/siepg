<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Informes de Contabilidad con el formato del Área contable:
 *   - el número es el del año seguido de las iniciales de quien firma (271/JBDP), sin el año: puede repetirse en
 *     otro año, así que deja de ser único solo y pasa a serlo por año (la regla de fondo sigue siendo área, año y
 *     correlativo);
 *   - el informe de deuda guarda su cuadro de pagos por ciclo, para volver a armar el PDF.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tramite_informe', function (Blueprint $table) {
            $table->json('cuadro')->nullable()->after('monto_deuda')->comment('Informe de deuda: [{ciclo, detalle, saldo}]');
            $table->dropUnique(['numero']);
            $table->unique(['anio', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::table('tramite_informe', function (Blueprint $table) {
            $table->dropUnique(['anio', 'numero']);
            $table->unique('numero');
            $table->dropColumn('cuadro');
        });
    }
};
