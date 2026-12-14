<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ícono y color de cada tipo de constancia. El color identifica a la constancia en todo el módulo: en su tarjeta,
 * en los filtros y en el gráfico de reportes. Los valores posibles están en App\Models\Tramite\Tipo::COLORES.
 */
return new class extends Migration
{
    private const ESTILOS = [
        'matricula' => ['user-id-card', 'azul'],
        'egresado' => ['school', 'morado'],
        'noadeudo' => ['wallet', 'turquesa'],
        'estudios' => ['book-open', 'naranja'],
    ];

    public function up(): void
    {
        Schema::table('tramite_tipo', function (Blueprint $table) {
            $table->string('icono', 40)->nullable()->after('descripcion')->comment('Ícono de Boxicons Filled, sin "bx-"');
            $table->string('color', 20)->nullable()->after('icono')->comment('azul, morado, turquesa o naranja');
        });

        foreach (self::ESTILOS as $codigo => [$icono, $color]) {
            DB::table('tramite_tipo')->where('codigo', $codigo)->update(['icono' => $icono, 'color' => $color]);
        }
    }

    public function down(): void
    {
        Schema::table('tramite_tipo', function (Blueprint $table) {
            $table->dropColumn(['icono', 'color']);
        });
    }
};
