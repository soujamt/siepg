<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Qué debe cumplir cada requisito, en una frase que se lee igual en todas las pantallas del estudiante: que va en PDF y cuánto puede
 * pesar lo dice el módulo. Solo cambia los textos con que se instaló; el que Administración haya escrito se queda.
 */
return new class extends Migration
{
    private const TEXTOS = [
        // código => [el de antes, el nuevo]
        'solicitud' => ['Dirigida al director y firmada. PDF de hasta 5 MB.', 'Firmada y dirigida al director de la Escuela de Posgrado.'],
        'record' => ['El que genera SIEPG en tu plataforma o el que emite la universidad. PDF de hasta 5 MB.', 'El de SIEPG o el oficial de la universidad. En los dos casos, con firma y sello.'],
        'dni' => ['Ambas caras en un solo PDF de hasta 5 MB.', 'Las dos caras en un solo PDF.'],
    ];

    public function up(): void
    {
        foreach (self::TEXTOS as $codigo => [$antes, $nuevo]) {
            $this->cambiar($codigo, $antes, $nuevo);
        }
    }

    public function down(): void
    {
        foreach (self::TEXTOS as $codigo => [$antes, $nuevo]) {
            $this->cambiar($codigo, $nuevo, $antes);
        }
    }

    private function cambiar(string $codigo, string $de, string $a): void
    {
        DB::table('tramite_requisito')->where('codigo', $codigo)->where('descripcion', $de)->update(['descripcion' => $a]);
    }
};
