<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Constancias con el formato de la Oficina de Posgrado:
 *   - el número lleva la sigla del tipo y un correlativo del año para todas (CM810, CE815, CNA816, CES817): la
 *     sigla va en tramite_tipo y, como el número puede repetirse en otro año, deja de ser único solo y pasa a
 *     serlo por año (la regla de fondo sigue siendo año y correlativo);
 *   - la constancia guarda los datos del récord académico que escribe Secretaría al generarla (la fecha de
 *     matrícula, la de egreso o el ciclo que cursa), que SIEPG no tiene, para volver a armar el PDF.
 */
return new class extends Migration
{
    private const SIGLAS = ['matricula' => 'CM', 'egresado' => 'CE', 'noadeudo' => 'CNA', 'estudios' => 'CES'];

    public function up(): void
    {
        Schema::table('tramite_tipo', function (Blueprint $table) {
            $table->string('sigla', 6)->nullable()->unique()->after('codigo')->comment('Va antes del número de la constancia: CNA816');
        });

        foreach (self::SIGLAS as $codigo => $sigla) {
            DB::table('tramite_tipo')->where('codigo', $codigo)->update(['sigla' => $sigla]);
        }

        Schema::table('tramite_constancia', function (Blueprint $table) {
            $table->json('datos')->nullable()->after('numero')->comment('Del récord académico: {fecha_matricula, fecha_egreso, ciclo}');
            $table->dropUnique(['numero']);
            $table->unique(['anio', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::table('tramite_constancia', function (Blueprint $table) {
            $table->dropUnique(['anio', 'numero']);
            $table->unique('numero');
            $table->dropColumn('datos');
        });

        Schema::table('tramite_tipo', function (Blueprint $table) {
            $table->dropUnique(['sigla']);
            $table->dropColumn('sigla');
        });
    }
};
