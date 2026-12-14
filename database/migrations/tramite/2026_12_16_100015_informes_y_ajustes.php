<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Informes que genera el sistema en la ruta del expediente (App\Services\Tramite\Informes):
 *   - Contabilidad: de no adeudo al marcar «No tiene deuda», o de deuda al marcar «Tiene deuda»;
 *   - Coordinación Académica: el informe para Dirección.
 * Cada área numera los suyos por año (012-2026-CONT-EPG) en tramite_correlativo. Se guarda el texto, quién lo firma
 * tal como era ese día y el PDF en el disco privado: el documento ya no cambia aunque cambie el responsable o su firma.
 *
 * tramite_ajuste guarda datos que Administración registra para los documentos: el nombre del año y el director.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tramite_informe', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->increments('id_tramite_informe');
            $table->unsignedInteger('id_tramite_expediente');
            $table->unsignedInteger('id_tramite_area');
            $table->unsignedInteger('id_tramite_evaluacion')->nullable()->comment('La revisión de pagos, en los de Contabilidad');
            $table->string('clase', 20)->comment('no_adeudo, deuda o direccion');
            $table->unsignedSmallInteger('anio');
            $table->unsignedInteger('correlativo');
            $table->string('numero', 30)->unique()->comment('012-2026-CONT-EPG');
            $table->date('fecha');
            $table->string('para', 255);
            $table->string('asunto', 255);
            $table->string('referencia', 255)->nullable();
            $table->text('antecedentes');
            $table->text('analisis');
            $table->text('conclusion');
            $table->text('recomendacion');
            $table->decimal('monto_deuda', 10, 2)->nullable();
            $table->integer('firmado_por')->comment('Responsable del área ese día, o quien lo generó si no había');
            $table->string('firmante_nombre', 255);
            $table->string('firmante_documento', 20)->nullable();
            $table->string('firmante_cargo', 255);
            $table->boolean('con_firma')->default(false)->comment('Salió con la firma cargada; si no, se firma a mano');
            $table->integer('elaborado_por');
            $table->string('ruta_pdf', 500)->nullable();
            $table->timestamps();

            $table->unique(['id_tramite_area', 'anio', 'correlativo']);
            $table->index(['id_tramite_expediente', 'clase']);
            $table->foreign('id_tramite_expediente')->references('id_tramite_expediente')->on('tramite_expediente');
            $table->foreign('id_tramite_area')->references('id_tramite_area')->on('tramite_area');
            $table->foreign('id_tramite_evaluacion')->references('id_tramite_evaluacion')->on('tramite_evaluacion');
            $table->foreign('firmado_por')->references('id_usuario')->on('usuario');
            $table->foreign('elaborado_por')->references('id_usuario')->on('usuario');
        });

        Schema::create('tramite_ajuste', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_spanish_ci';

            $table->string('clave', 60)->primary()->comment('director.nombre, director.cargo, anio.2026...');
            $table->string('valor', 500)->nullable();
            $table->integer('actualizado_por')->nullable();
            $table->timestamps();

            $table->foreign('actualizado_por')->references('id_usuario')->on('usuario');
        });

        Schema::table('tramite_correlativo', function (Blueprint $table) {
            $table->string('serie', 20)->comment('expediente, constancia, informe_contabilidad o informe_coordinacion')->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tramite_ajuste');
        Schema::dropIfExists('tramite_informe');
        Schema::table('tramite_correlativo', function (Blueprint $table) {
            $table->string('serie', 20)->comment('expediente o constancia')->change();
        });
    }
};
