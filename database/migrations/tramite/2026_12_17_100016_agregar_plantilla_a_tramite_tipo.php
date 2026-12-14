<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Texto de la constancia de cada tipo, el que va después de «HACE CONSTAR QUE:», con los datos entre corchetes
 * ([ESTUDIANTE], [PROGRAMA]...). Vacío usa el texto predeterminado del tipo (App\Services\Tramite\PlantillaConstancia).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tramite_tipo', function (Blueprint $table) {
            $table->text('plantilla')->nullable()->after('descripcion')->comment('Texto de la constancia; vacío usa el predeterminado');
        });
    }

    public function down(): void
    {
        Schema::table('tramite_tipo', function (Blueprint $table) {
            $table->dropColumn('plantilla');
        });
    }
};
